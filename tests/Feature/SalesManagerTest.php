<?php

namespace Tests\Feature;

use App\Models\Client;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_sales_manager_displays_current_clients_sorted_by_due_date_and_filters_stats(): void
    {
        $overdue = Client::create([
            'name'          => 'Overdue Build',
            'bucket'        => 'current_clients',
            'due_date'      => Carbon::today()->subDays(2)->toDateString(),
            'project_value' => 40000,
            'sales_stage'   => 'estimation',
        ]);

        $upcoming = Client::create([
            'name'          => 'Next Week Build',
            'bucket'        => 'current_clients',
            'due_date'      => Carbon::today()->addDays(5)->toDateString(),
            'project_value' => 85000,
            'sales_stage'   => 'invoice',
        ]);

        // Non-current client must NOT appear in Sales Manager queue
        Client::create([
            'name'   => 'Calling Lead Only',
            'bucket' => 'calling_system',
        ]);

        $this->get(route('sales-manager.index'))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$overdue->id, $upcoming->id])
            ->assertSee('Overdue Build')
            ->assertSee('Next Week Build')
            ->assertSee('$125,000');

        // Sort by project_value puts $85,000 client first
        $this->get(route('sales-manager.index', ['sort' => 'project_value']))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$upcoming->id, $overdue->id]);

        // Overdue filter excludes upcoming from the queue
        $this->get(route('sales-manager.index', ['filter' => 'overdue']))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$overdue->id]);
    }

    public function test_pipeline_updates_directly_on_client_via_json_without_opportunity_table(): void
    {
        $client = Client::create([
            'name'   => 'Direct Client Pipeline',
            'bucket' => 'current_clients',
        ]);

        $this->patchJson(route('sales-manager.pipeline.update', $client), [
            'sales_stage'    => 'estimation',
            'met_with_owner' => true,
            'project_value'  => 54250.50,
            'stage_notes'    => [
                'met_owner'   => 'Met owner on Tuesday.',
                'samples'     => 'Sent 3 white oak boards.',
                'measurement' => '2,800 sq ft total.',
                'estimate'    => 'Sent $54,250.50 proposal.',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('sales_stage', 'estimation')
            ->assertJsonPath('met_with_owner', true)
            ->assertJsonPath('project_value', 54250.5);

        $client = $client->fresh();
        $this->assertSame('estimation', $client->sales_stage);
        $this->assertTrue($client->met_with_owner);
        $this->assertEquals(54250.50, (float) $client->project_value);
        $this->assertSame('Sent 3 white oak boards.', $client->sales_stage_notes['samples']);
    }

    public function test_due_date_supports_specific_date_cpe_stage_trigger_and_clear(): void
    {
        $client = Client::create([
            'name'   => 'Schedule Client',
            'bucket' => 'current_clients',
        ]);

        // Set specific date
        $this->post(route('sales-manager.due-date.update', $client), [
            'mode'     => 'date',
            'due_date' => '2026-12-20',
        ])->assertRedirect();

        $client = $client->fresh();
        $this->assertSame('2026-12-20', $client->due_date?->toDateString());
        $this->assertNull($client->due_stage_trigger);

        // Switch to CPE stage trigger
        $this->post(route('sales-manager.due-date.update', $client), [
            'mode'              => 'stage',
            'due_stage_trigger' => 'drywall',
        ])->assertRedirect();

        $client = $client->fresh();
        $this->assertNull($client->due_date);
        $this->assertSame('drywall', $client->due_stage_trigger);

        // Clear schedule
        $this->post(route('sales-manager.due-date.update', $client), [
            'mode' => 'clear',
        ])->assertRedirect();

        $client = $client->fresh();
        $this->assertNull($client->due_date);
        $this->assertNull($client->due_stage_trigger);
    }

    public function test_attach_detach_shared_notes_files_stage_correction_transfer_and_csv_export(): void
    {
        Storage::fake('public');

        $primary = Client::create([
            'name'                     => '=FormulaTest Client',
            'site_address'             => '100 Main St, Surrey, BC',
            'bucket'                   => 'current_clients',
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
            'project_value'            => 35000,
        ]);

        $nearby = Client::create([
            'name'         => 'Nearby Visit Site',
            'site_address' => '104 Main St, Surrey, BC',
            'bucket'       => 'visit_in_person',
        ]);

        // Attach & detach
        $this->post(route('sales-manager.attach.store', $primary), [
            'attached_client_ids' => [$primary->id, $nearby->id],
        ])->assertRedirect();

        $this->assertCount(1, $primary->fresh()->attachedClients);
        $this->assertSame($nearby->id, $primary->fresh()->attachedClients->first()->id);

        $this->delete(route('sales-manager.attach.destroy', [$primary, $nearby]))->assertRedirect();
        $this->assertCount(0, $primary->fresh()->attachedClients);

        // Shared rich-text note (XSS sanitized)
        $this->post(route('sales-manager.notes.store', $primary), [
            'body' => '<p><b>Sales call:</b> Ready to measure.<script>alert(1)</script></p>',
        ])->assertRedirect();

        $note = $primary->notes()->first();
        $this->assertNotNull($note);
        $this->assertSame('sales', $note->context);
        $this->assertStringNotContainsString('<script>', $note->body);

        // Upload & delete sample file
        $file = UploadedFile::fake()->create('oak-sample.jpg', 100, 'image/jpeg');
        $this->post(route('sales-manager.files.store', $primary), [
            'category' => 'sample',
            'files'    => [$file],
        ])->assertRedirect();

        $storedFile = $primary->files()->first();
        $this->assertNotNull($storedFile);
        $this->assertSame('sample', $storedFile->category);
        Storage::disk('public')->assertExists($storedFile->path);

        // 1-tap stage correction
        $this->post(route('sales-manager.correct-stage', $primary), [
            'actual_stage'      => 'drywall',
            'actual_completion' => 25,
        ])->assertRedirect();

        $primary = $primary->fresh();
        $this->assertSame('drywall', $primary->current_stage);
        $this->assertSame(25, $primary->current_stage_completion);
        $this->assertSame('synced', $primary->cpe_sync_status);

        // CSV Export escapes formula injection
        $csvResponse = $this->get(route('sales-manager.export'));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=FormulaTest Client", $csvContent);

        // Delete file cleans disk
        $this->delete(route('sales-manager.files.destroy', [$primary, $storedFile]))->assertRedirect();
        Storage::disk('public')->assertMissing($storedFile->path);

        // Transfer out to Future preserves shared notes and leaves Current Clients
        $this->post(route('sales-manager.transfer', $primary), [
            'to_bucket' => 'future',
            'reason'    => 'Next build in spring',
        ])->assertRedirect();

        $primary = $primary->fresh(['notes']);
        $this->assertSame('future', $primary->bucket);
        $this->assertSame('not_required', $primary->cpe_sync_status);
        $this->assertCount(1, $primary->notes);
    }
}
