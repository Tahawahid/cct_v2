<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CpeMultiplierCategory;
use App\Models\CpeStage;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeCalculator;
use App\Services\Cpe\CpeProgressionService;
use App\Services\Cpe\CpeSyncService;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CoreSchemaAndCpeFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
    }

    public function test_cpe_seeder_is_idempotent_and_loads_expected_catalog(): void
    {
        $this->seed(CpeSeeder::class);

        $this->assertSame(14, CpeStage::count());
        $this->assertSame(9, CpeMultiplierCategory::count());
    }

    public function test_client_allows_all_fields_optional_and_prioritizes_name(): void
    {
        $empty = Client::create([]);
        $this->assertSame("Unnamed Project #{$empty->id}", $empty->display_name);
        $this->assertSame('entries', $empty->bucket);

        $named = Client::create([
            'name'         => 'Oakridge Custom Build',
            'site_address' => '12345 20 Ave, Surrey, BC',
        ]);

        $this->assertSame('Oakridge Custom Build', $named->display_name);
        $this->assertNotNull($named->site_address_fingerprint);
    }

    public function test_repeatable_contacts_and_shared_notes_stay_with_client_across_transfers(): void
    {
        $client = Client::create([
            'name'          => 'Maple Ridge Project',
            'current_stage' => 'framing',
        ]);

        $client->contacts()->create([
            'role'       => 'builder',
            'name'       => 'Alex Builder',
            'phone'      => '6045551234',
            'email'      => 'alex@builders.ca',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $client->contacts()->create([
            'role'       => 'developer',
            'name'       => 'Priya Dev',
            'phone'      => '1-778-555-9876',
            'email'      => 'priya@devco.ca',
            'is_primary' => false,
            'sort_order' => 1,
        ]);

        $client->notes()->create([
            'context' => 'entry',
            'body'    => 'Spotted from road, framing underway.',
        ]);

        /** @var ClientTransferService $transfers */
        $transfers = app(ClientTransferService::class);
        $transfers->transfer($client, 'calling_system', source: 'entry');
        $transfers->transfer($client->fresh(), 'current_clients', source: 'calling');

        $client = $client->fresh(['contacts', 'notes', 'transfers']);

        $this->assertSame('current_clients', $client->bucket);
        $this->assertCount(2, $client->contacts);
        $this->assertSame('(604) 555-1234', $client->contacts[0]->phone);
        $this->assertSame('(778) 555-9876', $client->contacts[1]->phone);
        $this->assertCount(1, $client->notes);
        $this->assertSame('Spotted from road, framing underway.', $client->notes[0]->body);
        $this->assertCount(2, $client->transfers);
    }

    public function test_cpe_calculator_stretches_duration_for_slower_multipliers_and_caps_extremes(): void
    {
        /** @var CpeCalculator $calculator */
        $calculator = app(CpeCalculator::class);
        $asOf = Carbon::parse('2026-01-01');

        // Baseline 1.0x from Framing 0% (15% overall) to Flooring 85% => 70% * 196 = 137.2 => 138 days
        $baseline = $calculator->calculate([
            'current_stage'            => 'framing',
            'current_stage_completion' => 0,
        ], $asOf);

        $this->assertSame(1.0, $baseline['total_multiplier']);
        $this->assertSame(196, $baseline['total_scaled_days']);
        $this->assertSame(138, $baseline['projected_days']);
        $this->assertSame('2026-05-19', $baseline['projected_flooring_date']);

        // Slower project: Mansion (2.0x) * Owner-Builder (1.4x) = 2.8x => takes 2.8x LONGER
        $slower = $calculator->calculate([
            'current_stage'  => 'framing',
            'builder_type'   => 'owner_builder',
            'square_footage' => '5000_7000',
        ], $asOf);

        $this->assertSame(2.8, $slower['total_multiplier']);
        $this->assertGreaterThan($baseline['projected_days'], $slower['projected_days']);

        // Extreme combination gets safely clamped to max_total_multiplier (5.0)
        $extreme = $calculator->calculate([
            'current_stage'            => 'excavation',
            'work_activity_level'      => 'very_low',
            'materials_status'         => 'not_for_current_stage',
            'builder_type'             => 'owner_builder',
            'visible_bottlenecks'      => ['multiple_bottlenecks'],
            'stories'                  => 'four_plus_stories',
            'square_footage'           => '12000_plus',
            'lot_type'                 => 'steep_slope',
            'neighborhood_type'        => 'heritage_district',
            'architectural_complexity' => 'heritage_style',
        ], $asOf);

        $this->assertGreaterThan(5.0, $extreme['raw_multiplier']);
        $this->assertSame(5.0, $extreme['total_multiplier']);
    }

    public function test_cpe_progression_advances_stage_triggers_due_date_and_logs_field_corrections(): void
    {
        $start = Carbon::parse('2026-01-01');
        $client = Client::create([
            'name'                     => 'Delta Build',
            'bucket'                   => 'current_clients',
            'current_stage'            => 'framing',
            'current_stage_completion' => 0,
            'due_stage_trigger'        => 'windows',
        ]);

        /** @var CpeProgressionService $progression */
        $progression = app(CpeProgressionService::class);
        $progression->captureAnchor($client, $start);

        // Advance 50 days at 196 baseline => +0.255 overall => 0.15 + 0.255 = 0.405 (Windows!)
        $later = $start->copy()->addDays(50);
        $changed = $progression->applyAutoProgression($client, $later);

        $client = $client->fresh();
        $this->assertTrue($changed);
        $this->assertSame('windows', $client->current_stage);
        $this->assertSame('2026-02-20', $client->due_date?->toDateString());
        $this->assertNull($client->due_stage_trigger);

        // Field override: user drives past and sees it is actually still in Roofing 50%
        $observation = $progression->recordFieldCorrection(
            client: $client,
            actualStageKey: 'roofing',
            actualCompletion: 50,
            notes: 'Roofing still halfway done.',
            observedAt: $later,
        );

        $this->assertSame('stage_correction', $observation->source);
        $this->assertSame('windows', $observation->predicted_stage);
        $this->assertSame('roofing', $observation->observed_stage);
        $this->assertSame(50, $observation->observed_stage_completion);
        $this->assertSame(50, $observation->days_since_anchor);

        $client = $client->fresh();
        $this->assertSame('roofing', $client->current_stage);
        $this->assertSame(50, $client->current_stage_completion);
    }

    public function test_cpe_sync_policy_only_syncs_active_buckets_and_handles_static_or_incomplete(): void
    {
        /** @var ClientTransferService $transfers */
        $transfers = app(ClientTransferService::class);

        // 1. Current Clients with stage => synced + prediction run created
        $active = Client::create(['name' => 'Active Site', 'current_stage' => 'foundation']);
        $active = $transfers->transfer($active, 'current_clients');
        $this->assertSame('synced', $active->cpe_sync_status);
        $this->assertNotNull($active->projected_flooring_date);
        $this->assertCount(1, $active->cpePredictionRuns);

        // 2. Calling System with no stage yet => incomplete (no crash)
        $noStage = Client::create(['name' => 'No Stage Yet']);
        $noStage = $transfers->transfer($noStage, 'calling_system');
        $this->assertSame('incomplete', $noStage->cpe_sync_status);

        // 3. Future => static (not_required)
        $future = Client::create(['name' => 'Future Builder', 'current_stage' => 'framing']);
        $future = $transfers->transfer($future, 'future');
        $this->assertSame('not_required', $future->cpe_sync_status);

        // 4. Wait for Development => static + sets wait_until_date & due_date
        $wait = Client::create(['name' => 'Empty Lot']);
        $wait = $transfers->transfer($wait, 'wait_for_development', waitMonths: 3);
        $this->assertSame('not_required', $wait->cpe_sync_status);
        $this->assertNotNull($wait->wait_until_date);
        $this->assertSame($wait->wait_until_date->toDateString(), $wait->due_date?->toDateString());

        // 5. Trashed => soft deleted + remembers previous_bucket
        $transfers->transfer($active, 'trashed', reason: 'Completed elsewhere');
        $trashed = Client::withTrashed()->find($active->id);
        $this->assertTrue($trashed->trashed());
        $this->assertSame('current_clients', $trashed->previous_bucket);

        // 6. Batch command runs cleanly
        $this->artisan('cpe:sync')->assertExitCode(0);
    }
}
