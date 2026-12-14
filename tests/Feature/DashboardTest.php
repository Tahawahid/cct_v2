<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientCall;
use App\Models\ClientContact;
use App\Models\ClientNote;
use App\Models\ClientObservation;
use App\Models\ClientTransfer;
use App\Models\EntryImport;
use App\Models\EntryImportRow;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_dashboard_renders_live_kpis_queues_radar_pipeline_and_notes(): void
    {
        $salesClient = Client::create([
            'name'                    => 'Maple Ridge Custom Estate',
            'site_address'            => '12300 240 St, Maple Ridge, BC',
            'bucket'                  => 'current_clients',
            'sales_stage'             => 'sent_quote',
            'project_value'           => 84500,
            'due_date'                => now()->subDays(2)->toDateString(),
            'current_stage'           => 'drywall',
            'cpe_overall_percent'     => 0.78,
            'projected_flooring_date' => now()->addDays(18)->toDateString(),
        ]);

        ClientContact::create([
            'client_id'  => $salesClient->id,
            'role'       => 'builder',
            'name'       => 'Harpreet Gill',
            'phone'      => '604-555-1200',
            'is_primary' => true,
        ]);

        ClientNote::create([
            'client_id' => $salesClient->id,
            'context'   => 'sales_manager',
            'body'      => '<p><strong>White oak quote</strong> sent and awaiting approval.</p>',
        ]);

        ClientTransfer::create([
            'client_id'      => $salesClient->id,
            'from_bucket'    => 'calling_system',
            'to_bucket'      => 'current_clients',
            'reason'         => 'Owner asked for quote',
            'transferred_at' => now(),
        ]);

        $callingLead = Client::create([
            'name'                     => 'Langley Ready Caller',
            'site_address'             => '20410 72 Ave, Langley, BC',
            'bucket'                   => 'calling_system',
            'current_stage'            => 'framing',
            'current_stage_completion' => 70,
            'projected_flooring_date'  => now()->addDays(35)->toDateString(),
            'cpe_overall_percent'      => 0.62,
        ]);

        ClientCall::create([
            'client_id' => $callingLead->id,
            'answered'  => true,
            'called_at' => now()->subDays(3),
            'notes'     => 'Spoke with builder',
        ]);

        $waitLot = Client::create([
            'name'            => 'Surrey Hold Lot',
            'site_address'    => '15400 88 Ave, Surrey, BC',
            'bucket'          => 'wait_for_development',
            'wait_until_date' => now()->subDay()->toDateString(),
        ]);

        ClientObservation::create([
            'client_id'      => $salesClient->id,
            'observed_stage' => 'drywall',
            'source'         => 'stage_correction',
            'observed_at'    => now(),
        ]);

        $import = EntryImport::create([
            'original_filename' => 'leads.csv',
            'total_rows'        => 1,
            'status'            => 'queued',
        ]);

        EntryImportRow::create([
            'entry_import_id' => $import->id,
            'row_number'      => 2,
            'raw_data'        => ['name' => 'Queued Lead'],
            'normalized_data' => ['name' => 'Queued Lead'],
            'status'          => 'pending',
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Daily Construction Pipeline');
        $response->assertSee('Maple Ridge Custom Estate');
        $response->assertSee('Langley Ready Caller');
        $response->assertSee('Surrey Hold Lot');
        $response->assertSee('$84,500');
        $response->assertSee('White oak quote');
        $response->assertSee('Owner asked for quote');

        $response->assertViewHas('kpis', function (array $kpis): bool {
            return $kpis['sales_overdue'] === 1
                && $kpis['action_today'] === 2 // 1 overdue sales + 1 ready wait lot
                && $kpis['ready_to_call'] === 1
                && $kpis['flooring_45d'] === 2
                && (int) $kpis['pipeline_value'] === 84500
                && $kpis['pending_csv_rows'] === 1;
        });

        $response->assertViewHas('activityPulse', function (array $pulse): bool {
            return $pulse['calls_7d'] === 1
                && $pulse['answer_rate'] === 100
                && $pulse['corrections'] === 1;
        });
    }

    public function test_global_search_matches_name_address_phone_and_custom_role_label(): void
    {
        $salesClient = Client::create([
            'name'          => 'Kitsilano Modern Duplex',
            'site_address'  => '2910 W 4th Ave, Vancouver, BC',
            'bucket'        => 'current_clients',
            'current_stage' => 'paint',
        ]);

        ClientContact::create([
            'client_id'  => $salesClient->id,
            'role'       => 'other',
            'role_label' => 'Project Architect',
            'name'       => 'Elena Vance',
            'phone'      => '604-888-9911',
            'is_primary' => true,
        ]);

        $callingClient = Client::create([
            'name'          => 'Burnaby Townhouse Row',
            'site_address'  => '4510 Kingsway, Burnaby, BC',
            'bucket'        => 'calling_system',
            'current_stage' => 'framing',
        ]);

        // Too short returns empty list
        $this->getJson(route('global.search', ['q' => 'a']))
            ->assertOk()
            ->assertExactJson(['results' => []]);

        // Match by custom role_label
        $resRole = $this->getJson(route('global.search', ['q' => 'Architect']));
        $resRole->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.name', 'Kitsilano Modern Duplex')
            ->assertJsonPath('results.0.workspace_url', route('sales-manager.index', ['client' => $salesClient->id]))
            ->assertJsonPath('results.0.profile_url', route('entries.show', $salesClient));

        // Match by phone number
        $this->getJson(route('global.search', ['q' => '888-9911']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $salesClient->id);

        // Match by address for calling_system client returns calling workspace URL
        $this->getJson(route('global.search', ['q' => 'Kingsway']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $callingClient->id)
            ->assertJsonPath('results.0.workspace_url', route('calling-system.index', ['lane' => 'all', 'client' => $callingClient->id]));
    }
}
