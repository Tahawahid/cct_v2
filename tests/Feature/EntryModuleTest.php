<?php

namespace Tests\Feature;

use App\Models\Client;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EntryModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_entry_create_and_index_pages_render(): void
    {
        $this->get(route('entries.create'))
            ->assertOk()
            ->assertSee('Client / Project Name')
            ->assertSee('Add Person');

        $this->get(route('entries.index'))
            ->assertOk()
            ->assertSee('Route Entries');
    }

    public function test_completely_empty_entry_submission_succeeds_because_all_fields_are_optional(): void
    {
        $response = $this->post(route('entries.store'), [
            'contacts' => [
                ['role' => 'builder', 'name' => '', 'phone' => '', 'email' => '', 'is_primary' => 1],
            ],
        ]);

        $client = Client::first();
        $this->assertNotNull($client);
        $response->assertRedirect(route('entries.show', $client));
        $this->assertSame('entries', $client->bucket);
        $this->assertSame("Unnamed Project #{$client->id}", $client->display_name);
        $this->assertCount(0, $client->contacts);
    }

    public function test_entry_saves_primary_name_multiple_people_shared_note_photos_and_syncs_cpe(): void
    {
        Storage::fake('public');

        $photo = UploadedFile::fake()->create('site-front.jpg', 120, 'image/jpeg');

        $response = $this->post(route('entries.store'), [
            'name'                     => 'Westside Custom Residence',
            'site_address'             => '16594 22 Ave, Surrey, BC',
            'building_type'            => 'multiplex',
            'number_of_units'          => 2,
            'contacts'                 => [
                [
                    'role'       => 'builder',
                    'name'       => 'Sam Builder',
                    'phone'      => '6045551111',
                    'email'      => 'sam@builders.ca',
                    'is_primary' => 1,
                ],
                [
                    'role'       => 'developer',
                    'name'       => 'Maya Dev',
                    'phone'      => '7785552222',
                    'email'      => 'maya@dev.ca',
                    'is_primary' => 0,
                ],
                [
                    'role'       => 'contractor',
                    'name'       => '',
                    'phone'      => '',
                    'email'      => '',
                    'is_primary' => 0,
                ],
            ],
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
            'work_activity_level'      => 'high',
            'builder_type'             => 'established_builder',
            'visible_bottlenecks'      => ['access_problems'],
            'note'                     => 'Met builder on site, interested in engineered hardwood.',
            'photos'                   => [$photo],
            'bucket'                   => 'current_clients',
            'after_save'               => 'list',
        ]);

        $client = Client::with(['contacts', 'notes', 'files', 'observations', 'cpePredictionRuns'])->first();
        $response->assertRedirect(route('entries.show', $client));

        $this->assertSame('Westside Custom Residence', $client->display_name);
        $this->assertSame('current_clients', $client->bucket);
        $this->assertSame('multiplex', $client->building_type);
        $this->assertSame(2, $client->number_of_units);

        // Blank third contact ignored; first two saved cleanly with formatted phones
        $this->assertCount(2, $client->contacts);
        $this->assertSame('builder', $client->contacts[0]->role);
        $this->assertSame('(604) 555-1111', $client->contacts[0]->phone);
        $this->assertSame('developer', $client->contacts[1]->role);
        $this->assertSame('(778) 555-2222', $client->contacts[1]->phone);

        // Shared note + site photo + initial observation + CPE synced
        $this->assertCount(1, $client->notes);
        $this->assertSame('entry', $client->notes[0]->context);
        $this->assertCount(1, $client->files);
        Storage::disk('public')->assertExists($client->files[0]->path);
        $this->assertCount(1, $client->observations);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertNotNull($client->projected_flooring_date);
        $this->assertCount(1, $client->cpePredictionRuns);
    }

    public function test_wait_for_development_and_save_and_add_another_redirect(): void
    {
        $response = $this->post(route('entries.store'), [
            'name'        => 'Future Lot Surrey',
            'bucket'      => 'wait_for_development',
            'wait_months' => 6,
            'after_save'  => 'new',
        ]);

        $response->assertRedirect(route('entries.create'));

        $client = Client::first();
        $this->assertSame('wait_for_development', $client->bucket);
        $this->assertSame('not_required', $client->cpe_sync_status);
        $this->assertNotNull($client->wait_until_date);
    }

    public function test_edit_entry_appends_shared_notes_and_updates_contacts(): void
    {
        $client = Client::create([
            'name'   => 'Initial Name',
            'bucket' => 'entries',
        ]);
        $client->notes()->create(['context' => 'entry', 'body' => 'First note']);

        $this->get(route('entries.edit', $client))->assertOk();

        $this->put(route('entries.update', $client), [
            'name'          => 'Updated Project Name',
            'current_stage' => 'drywall',
            'bucket'        => 'calling_system',
            'note'          => 'Second note added on edit',
            'contacts'      => [
                ['role' => 'contractor', 'name' => 'Ray', 'phone' => '6048059251', 'email' => '', 'is_primary' => 1],
            ],
        ])->assertRedirect(route('entries.show', $client));

        $client = $client->fresh(['contacts', 'notes']);
        $this->assertSame('Updated Project Name', $client->name);
        $this->assertSame('calling_system', $client->bucket);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertCount(2, $client->notes);
        $this->assertCount(1, $client->contacts);
        $this->assertSame('contractor', $client->contacts[0]->role);
    }

    public function test_live_cpe_preview_and_non_blocking_address_check_endpoints(): void
    {
        $existing = Client::create([
            'name'         => 'Existing House',
            'site_address' => '1234 Main St, Surrey, BC',
            'bucket'       => 'calling_system',
        ]);

        $this->getJson(route('entries.check-address', ['address' => '  1234  main st, surrey, bc ']))
            ->assertOk()
            ->assertJsonPath('match.id', $existing->id)
            ->assertJsonPath('match.display_name', 'Existing House');

        $this->postJson(route('entries.cpe-preview'), [
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
            'builder_type'             => 'owner_builder',
        ])
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('stage_label', 'Framing')
            ->assertJsonPath('total_multiplier', 1.4);
    }

    public function test_custom_other_role_label_and_multiple_sanitized_rich_text_notes(): void
    {
        $response = $this->post(route('entries.store'), [
            'name'     => 'Burnaby Heritage Build',
            'contacts' => [
                [
                    'role'       => 'other',
                    'role_label' => 'Project Architect',
                    'name'       => 'Elena Vance',
                    'phone'      => '6045553333',
                    'email'      => 'elena@arch.ca',
                    'is_primary' => 1,
                ],
                [
                    'role'       => 'builder',
                    'role_label' => 'Should Be Ignored',
                    'name'       => 'Dan Builder',
                    'phone'      => '',
                    'email'      => '',
                    'is_primary' => 0,
                ],
            ],
            'notes' => [
                '<p><b>Important:</b> Client wants <i>white oak</i> flooring.<script>alert("xss")</script></p>',
                '<ul><li>Measure kitchen</li><li onclick="evil()">Bring samples</li></ul>',
                '<p><br></p>',
                '   ',
            ],
        ]);

        $client = Client::with(['contacts', 'notes'])->first();
        $response->assertRedirect(route('entries.show', $client));

        $this->assertSame('other', $client->contacts[0]->role);
        $this->assertSame('Project Architect', $client->contacts[0]->role_label);
        $this->assertSame('Project Architect', $client->contacts[0]->display_role);
        $this->assertNull($client->contacts[1]->role_label);
        $this->assertSame('Builder', $client->contacts[1]->display_role);

        // Only the 2 non-empty notes saved; XSS stripped; formatting preserved
        $this->assertCount(2, $client->notes);
        $bodies = $client->notes->pluck('body')->implode("\n");
        $this->assertStringContainsString('<b>Important:</b>', $bodies);
        $this->assertStringContainsString('<i>white oak</i>', $bodies);
        $this->assertStringContainsString('<ul><li>Measure kitchen</li><li>Bring samples</li></ul>', $bodies);
        $this->assertStringNotContainsString('<script>', $bodies);
        $this->assertStringNotContainsString('onclick', $bodies);

        // Index renders the custom role label, latest formatted note, and "+1 more note"
        $this->get(route('entries.index'))
            ->assertOk()
            ->assertSee('Project Architect')
            ->assertSee('<ul><li>Measure kitchen</li><li>Bring samples</li></ul>', false)
            ->assertSee('+1 more note');

        // Edit page renders all existing shared notes with safe formatting
        $this->get(route('entries.edit', $client))
            ->assertOk()
            ->assertSee('<b>Important:</b>', false);
    }

    public function test_entry_create_renders_all_14_construction_stages(): void
    {
        $this->get(route('entries.create'))
            ->assertOk()
            ->assertSee('1. Excavation')
            ->assertSee('3. Framing')
            ->assertSee('14. Flooring');
    }

    public function test_entry_show_displays_details_and_supports_inline_notes_transfer_and_stage_correction(): void
    {
        $client = Client::create([
            'name'                     => 'Langley View Build',
            'site_address'             => '20465 69 Ave, Langley, BC',
            'bucket'                   => 'current_clients',
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
            'project_value'            => 52000,
        ]);

        $client->contacts()->create([
            'role'       => 'other',
            'role_label' => 'Site Manager',
            'name'       => 'Liam Grant',
            'phone'      => '6045557890',
            'email'      => 'liam@build.ca',
            'is_primary' => true,
        ]);

        // View entry detail page
        $this->get(route('entries.show', $client))
            ->assertOk()
            ->assertSee('Langley View Build')
            ->assertSee('20465 69 Ave, Langley, BC')
            ->assertSee('Site Manager')
            ->assertSee('Liam Grant')
            ->assertSee('$52,000');

        // Add inline rich-text note
        $this->post(route('entries.notes.store', $client), [
            'body' => '<p><b>Update:</b> Roof trusses arrived.<script>bad()</script></p>',
        ])->assertRedirect(route('entries.show', $client));

        $note = $client->notes()->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('<b>Update:</b>', $note->body);
        $this->assertStringNotContainsString('<script>', $note->body);

        // Delete inline note
        $this->delete(route('entries.notes.destroy', [$client, $note]))
            ->assertRedirect(route('entries.show', $client));
        $this->assertCount(0, $client->notes()->get());

        // 1-tap stage correction
        $this->post(route('entries.correct-stage', $client), [
            'actual_stage'      => 'roofing',
            'actual_completion' => 75,
            'notes'             => 'Roofing nearly finished today.',
        ])->assertRedirect(route('entries.show', $client));

        $client = $client->fresh(['observations']);
        $this->assertSame('roofing', $client->current_stage);
        $this->assertSame(75, $client->current_stage_completion);
        $this->assertSame('synced', $client->cpe_sync_status);
        $this->assertCount(1, $client->observations);
        $this->assertSame('stage_correction', $client->observations[0]->source);

        // Quick section transfer
        $this->post(route('entries.transfer', $client), [
            'to_bucket' => 'calling_system',
            'reason'    => 'Follow up by phone',
        ])->assertRedirect(route('entries.show', $client));

        $this->assertSame('calling_system', $client->fresh()->bucket);
    }
}
