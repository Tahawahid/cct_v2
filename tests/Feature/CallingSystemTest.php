<?php

namespace Tests\Feature;

use App\Models\Client;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CallingSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_calling_lanes_and_ready_priority_order(): void
    {
        // Due today -> should be #1 in Ready
        $dueToday = Client::create([
            'name'          => 'Due Today Lead',
            'bucket'        => 'calling_system',
            'due_date'      => Carbon::today()->toDateString(),
            'current_stage' => 'framing',
            'call_urgency'  => 5,
        ]);

        // Later construction stage (Drywall) -> #2 in Ready
        $drywall = Client::create([
            'name'          => 'Drywall Lead',
            'bucket'        => 'calling_system',
            'current_stage' => 'drywall',
            'call_urgency'  => 6,
        ]);

        // Earlier stage (Foundation) -> #3 in Ready
        $foundation = Client::create([
            'name'          => 'Foundation Lead',
            'bucket'        => 'calling_system',
            'current_stage' => 'foundation',
            'call_urgency'  => 9,
        ]);

        // Called 2 hours ago -> Cooldown lane
        $inCooldown = Client::create([
            'name'           => 'Cooldown Lead',
            'bucket'         => 'calling_system',
            'current_stage'  => 'finishes',
            'last_called_at' => now()->subHours(2),
            'call_count'     => 1,
        ]);

        // Scheduled for next week -> Scheduled lane
        $scheduled = Client::create([
            'name'          => 'Scheduled Lead',
            'bucket'        => 'calling_system',
            'due_date'      => Carbon::today()->addDays(4)->toDateString(),
            'current_stage' => 'framing',
        ]);

        // Ready lane order
        $this->get(route('calling-system.index', ['lane' => 'ready']))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$dueToday->id, $drywall->id, $foundation->id]);

        // Cooldown lane
        $this->get(route('calling-system.index', ['lane' => 'cooldown']))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$inCooldown->id]);

        // Scheduled lane
        $this->get(route('calling-system.index', ['lane' => 'scheduled']))
            ->assertOk()
            ->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$scheduled->id]);
    }

    public function test_logging_answered_call_copies_shared_note_and_moves_to_sales_manager(): void
    {
        $client = Client::create([
            'name'          => 'Warm Calling Lead',
            'bucket'        => 'calling_system',
            'current_stage' => 'drywall',
        ]);

        $contact = $client->contacts()->create([
            'role'       => 'builder',
            'name'       => 'Ray',
            'phone'      => '6045558888',
            'is_primary' => true,
        ]);

        $this->post(route('calling-system.log-call', $client), [
            'answered'             => 1,
            'contact_id'           => $contact->id,
            'outcome'              => 'Requested Measurement',
            'notes'                => 'Ready for flooring quote this Friday.',
            'copy_to_shared_notes' => 1,
            'call_urgency'         => 9,
            'due_date'             => '2026-12-10',
            'move_to'              => 'current_clients',
        ])->assertRedirect();

        $client = $client->fresh(['calls', 'notes']);
        $this->assertSame('current_clients', $client->bucket);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertSame(1, $client->call_count);
        $this->assertSame(0, $client->missed_call_count);
        $this->assertSame(9, $client->call_urgency);
        $this->assertSame('2026-12-10', $client->due_date?->toDateString());
        $this->assertCount(1, $client->calls);
        $this->assertTrue($client->calls[0]->answered);
        $this->assertCount(1, $client->notes);
        $this->assertSame('calling', $client->notes[0]->context);
    }

    public function test_fifth_missed_call_automatically_moves_lead_to_visit_in_person(): void
    {
        $client = Client::create([
            'name'              => 'Hard To Reach Site',
            'bucket'            => 'calling_system',
            'current_stage'     => 'framing',
            'call_count'        => 4,
            'missed_call_count' => 4,
        ]);

        $this->post(route('calling-system.log-call', $client), [
            'answered' => 0,
            'outcome'  => 'No Answer',
            'move_to'  => 'stay',
        ])->assertRedirect();

        $client = $client->fresh(['calls', 'transfers']);
        $this->assertSame('visit_in_person', $client->bucket);
        $this->assertSame(5, $client->call_count);
        $this->assertSame(5, $client->missed_call_count);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertCount(1, $client->transfers);
        $this->assertSame('calling_5_miss_rule', $client->transfers[0]->source);
    }

    public function test_calling_shared_notes_stage_correction_and_csv_export(): void
    {
        $client = Client::create([
            'name'          => '+FormulaLead',
            'bucket'        => 'calling_system',
            'current_stage' => 'framing',
        ]);

        $this->post(route('calling-system.notes.store', $client), [
            'body' => '<p><b>Callback:</b> Try morning.<script>x()</script></p>',
        ])->assertRedirect();

        $note = $client->notes()->first();
        $this->assertNotNull($note);
        $this->assertStringNotContainsString('<script>', $note->body);

        $this->post(route('calling-system.correct-stage', $client), [
            'actual_stage'      => 'cladding',
            'actual_completion' => 50,
        ])->assertRedirect();

        $this->assertSame('cladding', $client->fresh()->current_stage);

        $csv = $this->get(route('calling-system.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'+FormulaLead", $csv);
    }
}
