<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Services\ClientTransferService;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ResequencingSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_all_four_resequencing_sections_render_and_invalid_section_returns_404(): void
    {
        foreach (['visit-in-person', 'wait-for-development', 'future', 'trashed'] as $section) {
            $this->get(route('sections.index', ['section' => $section]))->assertOk();
        }

        $this->get('/sections/not-a-real-section')->assertNotFound();
    }

    public function test_visit_in_person_log_visit_updates_stage_adds_shared_note_and_transfers(): void
    {
        $client = Client::create([
            'name'                     => 'Panorama Visit Site',
            'site_address'             => '13242 56 Ave, Surrey, BC',
            'bucket'                   => 'visit_in_person',
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
        ]);

        $this->post(route('sections.visit.log', $client), [
            'actual_stage'      => 'drywall',
            'actual_completion' => 25,
            'note'              => 'Spoke to builder onsite, moving to Sales Manager.',
            'move_to'           => 'current_clients',
        ])->assertRedirect(route('sections.index', ['section' => 'visit-in-person']));

        $client = $client->fresh(['notes', 'observations']);
        $this->assertSame('current_clients', $client->bucket);
        $this->assertSame('drywall', $client->current_stage);
        $this->assertSame(25, $client->current_stage_completion);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertCount(1, $client->notes);
        $this->assertSame('visit', $client->notes[0]->context);
        $this->assertCount(1, $client->observations);
    }

    public function test_wait_for_development_extend_and_promote_and_future_activation(): void
    {
        $wait = Client::create([
            'name'            => 'Cleared Lot Wait',
            'bucket'          => 'wait_for_development',
            'wait_until_date' => Carbon::today()->toDateString(),
            'current_stage'   => 'excavation',
        ]);

        // Extend by 3 months
        $this->post(route('sections.wait.extend', $wait), ['months' => 3])
            ->assertRedirect(route('sections.index', ['section' => 'wait-for-development']));

        $expectedDate = Carbon::today()->addMonths(3)->toDateString();
        $this->assertSame($expectedDate, $wait->fresh()->wait_until_date?->toDateString());

        // Promote to Calling System -> activates CPE sync
        $this->post(route('sections.transfer', ['section' => 'wait-for-development', 'client' => $wait]), [
            'to_bucket' => 'calling_system',
            'reason'    => 'Excavation started',
        ])->assertRedirect();

        $wait = $wait->fresh();
        $this->assertSame('calling_system', $wait->bucket);
        $this->assertSame('synced', $wait->cpe_sync_status);
        $this->assertNull($wait->wait_until_date);

        // Future client activation into Sales Manager
        $future = Client::create([
            'name'          => 'Repeat Builder Future',
            'bucket'        => 'future',
            'current_stage' => 'foundation',
        ]);
        $future->notes()->create(['context' => 'entry', 'body' => 'Repeat client note']);

        $this->post(route('sections.transfer', ['section' => 'future', 'client' => $future]), [
            'to_bucket' => 'current_clients',
        ])->assertRedirect();

        $future = $future->fresh(['notes']);
        $this->assertSame('current_clients', $future->bucket);
        $this->assertSame('synced', $future->cpe_sync_status);
        $this->assertCount(1, $future->notes);
    }

    public function test_trashed_restore_returns_to_previous_bucket_and_force_delete_removes_permanently(): void
    {
        /** @var ClientTransferService $transfers */
        $transfers = app(ClientTransferService::class);

        $client = Client::create([
            'name'          => 'Restore Me Build',
            'bucket'        => 'current_clients',
            'current_stage' => 'framing',
        ]);
        $client->notes()->create(['context' => 'sales', 'body' => 'Keep this note']);

        $transfers->transfer($client, 'trashed', reason: 'Paused');
        $this->assertTrue(Client::withTrashed()->find($client->id)->trashed());

        // Restore -> returns to current_clients with note intact and CPE synced
        $this->post(route('sections.trashed.restore', $client->id))
            ->assertRedirect(route('sections.index', ['section' => 'trashed']));

        $restored = Client::find($client->id);
        $this->assertNotNull($restored);
        $this->assertSame('current_clients', $restored->bucket);
        $this->assertSame('synced', $restored->cpe_sync_status);
        $this->assertCount(1, $restored->notes);

        // Trash again and permanently delete
        $transfers->transfer($restored, 'trashed');
        $this->delete(route('sections.trashed.force-delete', $client->id))
            ->assertRedirect(route('sections.index', ['section' => 'trashed']));

        $this->assertNull(Client::withTrashed()->find($client->id));
    }

    public function test_section_csv_export_escapes_formula_injection(): void
    {
        Client::create([
            'name'   => '=EvilFutureBuilder',
            'bucket' => 'future',
        ]);

        $csv = $this->get(route('sections.export', ['section' => 'future']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'=EvilFutureBuilder", $csv);
    }
}
