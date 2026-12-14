<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientCall;
use App\Models\ClientContact;
use App\Models\ClientFile;
use App\Models\ClientMeasurement;
use App\Models\ClientNote;
use App\Models\ClientObservation;
use App\Models\ClientSample;
use App\Models\ClientTask;
use App\Models\ClientTransfer;
use App\Models\CpePredictionRun;
use App\Models\CpeSetting;
use App\Models\EntryImport;
use App\Models\EntryImportRow;
use App\Models\User;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use PDO;
use Tests\TestCase;

class LegacyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    private string $legacyDbPath;

    private string $legacyStoragePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);

        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cct2_legacy_test_'.uniqid();
        $this->legacyDbPath = $this->tempDir.DIRECTORY_SEPARATOR.'legacy.sqlite';
        $this->legacyStoragePath = $this->tempDir.DIRECTORY_SEPARATOR.'public';

        File::makeDirectory($this->legacyStoragePath.DIRECTORY_SEPARATOR.'client-photos', 0755, true);
        File::makeDirectory($this->legacyStoragePath.DIRECTORY_SEPARATOR.'measurement-photos', 0755, true);
        File::makeDirectory($this->legacyStoragePath.DIRECTORY_SEPARATOR.'sample-photos', 0755, true);

        file_put_contents($this->legacyStoragePath.DIRECTORY_SEPARATOR.'client-photos'.DIRECTORY_SEPARATOR.'site1.jpg', 'FAKE-JPG-SITE');
        file_put_contents($this->legacyStoragePath.DIRECTORY_SEPARATOR.'measurement-photos'.DIRECTORY_SEPARATOR.'meas1.jpg', 'FAKE-JPG-MEAS');
        file_put_contents($this->legacyStoragePath.DIRECTORY_SEPARATOR.'sample-photos'.DIRECTORY_SEPARATOR.'samp1.jpg', 'FAKE-JPG-SAMP');

        $this->buildSyntheticLegacyDatabase();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        File::delete(storage_path('app/public/client-photos/site1.jpg'));
        File::delete(storage_path('app/public/measurement-photos/meas1.jpg'));
        File::delete(storage_path('app/public/sample-photos/samp1.jpg'));
        parent::tearDown();
    }

    public function test_dry_run_and_idempotent_zero_loss_legacy_migration(): void
    {
        // 1. Dry-run inspects without writing any clients or users
        $this->artisan('cct:migrate-legacy', [
            '--source'  => $this->legacyDbPath,
            '--storage' => $this->legacyStoragePath,
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(0, Client::withTrashed()->count());
        $this->assertSame(0, User::count());

        // 2. First real run migrates everything with zero loss
        $this->artisan('cct:migrate-legacy', [
            '--source'  => $this->legacyDbPath,
            '--storage' => $this->legacyStoragePath,
        ])->assertSuccessful();

        // Users migrated preserving bcrypt hash, nullable email, hidden flag, and module_access
        $this->assertSame(2, User::count());
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('legacyAdminPass!', $admin->password));

        $caller = User::where('username', 'Western Caller')->firstOrFail();
        $this->assertNull($caller->email);
        $this->assertTrue($caller->canAccessModule('calling_system'));
        $this->assertFalse($caller->canAccessModule('sales_manager'));

        // CPE setting preserved
        $this->assertSame(210.0, (float) CpeSetting::where('key', 'total_project_days')->value('value'));

        // Clients: 2 legacy clients (1 active + 1 soft-deleted future_jobs) + 1 unlinked opportunity = 3 clients
        $this->assertSame(3, Client::withTrashed()->count());

        $c1 = Client::where('legacy_id', 10)->firstOrFail();
        $this->assertSame('Oakwood Legacy Site', $c1->name);
        $this->assertSame('multiplex', $c1->building_type); // duplex normalized to multiplex
        $this->assertSame('for_current_stage', $c1->materials_status);
        $this->assertSame('current_clients', $c1->bucket);
        $this->assertSame('estimation', $c1->sales_stage); // flattened from linked opportunity!
        $this->assertSame(62500.0, (float) $c1->project_value);

        // Soft-deleted future_jobs client mapped to `future` and still soft-deleted
        $c2 = Client::withTrashed()->where('legacy_id', 11)->firstOrFail();
        $this->assertSame('future', $c2->bucket);
        $this->assertNotNull($c2->deleted_at);

        // Unlinked opportunity flattened into a unified Client
        $unlinked = Client::where('name', 'Standalone Showhome')->firstOrFail();
        $this->assertSame('current_clients', $unlinked->bucket);
        $this->assertSame(44000.0, (float) $unlinked->project_value);

        // Contacts: builder from client #10 + opportunity contact on opp #100
        $this->assertSame(2, ClientContact::where('client_id', $c1->id)->count());

        // Child entities flattened from opportunity onto Client #10
        $this->assertSame(1, ClientSample::where('client_id', $c1->id)->count());
        $this->assertSame(1, ClientMeasurement::where('client_id', $c1->id)->count());
        $this->assertSame(1, ClientTask::where('client_id', $c1->id)->count());

        // History tables
        $this->assertGreaterThanOrEqual(3, ClientNote::where('client_id', $c1->id)->count());
        $this->assertSame(1, ClientCall::where('client_id', $c1->id)->count());
        $this->assertSame(2, ClientObservation::where('client_id', $c1->id)->count()); // 1 observation + 1 visit
        $this->assertSame(1, ClientTransfer::where('client_id', $c1->id)->count());
        $this->assertSame(1, CpePredictionRun::where('client_id', $c1->id)->count());

        // All 3 media files recorded AND physically copied into cct2 public storage
        $this->assertSame(3, ClientFile::where('client_id', $c1->id)->count());
        $this->assertFileExists(storage_path('app/public/client-photos/site1.jpg'));
        $this->assertFileExists(storage_path('app/public/measurement-photos/meas1.jpg'));
        $this->assertFileExists(storage_path('app/public/sample-photos/samp1.jpg'));

        // Legacy CSV import queue preserved
        $this->assertSame(1, EntryImport::count());
        $this->assertSame(1, EntryImportRow::where('status', 'pending')->count());

        // 3. Re-running migration a SECOND time is 100% idempotent (zero duplicates!)
        $snapshot = [
            'users'        => User::count(),
            'clients'      => Client::withTrashed()->count(),
            'contacts'     => ClientContact::count(),
            'notes'        => ClientNote::count(),
            'calls'        => ClientCall::count(),
            'observations' => ClientObservation::count(),
            'transfers'    => ClientTransfer::count(),
            'files'        => ClientFile::count(),
            'samples'      => ClientSample::count(),
            'measurements' => ClientMeasurement::count(),
            'tasks'        => ClientTask::count(),
            'cpe_runs'     => CpePredictionRun::count(),
            'imports'      => EntryImport::count(),
            'import_rows'  => EntryImportRow::count(),
        ];

        $this->artisan('cct:migrate-legacy', [
            '--source'  => $this->legacyDbPath,
            '--storage' => $this->legacyStoragePath,
        ])->assertSuccessful();

        $afterSecondRun = [
            'users'        => User::count(),
            'clients'      => Client::withTrashed()->count(),
            'contacts'     => ClientContact::count(),
            'notes'        => ClientNote::count(),
            'calls'        => ClientCall::count(),
            'observations' => ClientObservation::count(),
            'transfers'    => ClientTransfer::count(),
            'files'        => ClientFile::count(),
            'samples'      => ClientSample::count(),
            'measurements' => ClientMeasurement::count(),
            'tasks'        => ClientTask::count(),
            'cpe_runs'     => CpePredictionRun::count(),
            'imports'      => EntryImport::count(),
            'import_rows'  => EntryImportRow::count(),
        ];

        $this->assertSame($snapshot, $afterSecondRun);
    }

    private function buildSyntheticLegacyDatabase(): void
    {
        $pdo = new PDO('sqlite:'.$this->legacyDbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec("
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, email TEXT, email_verified_at TEXT, password TEXT, remember_token TEXT, created_at TEXT, updated_at TEXT, is_admin INTEGER, module_access TEXT, is_hidden INTEGER);
            CREATE TABLE cpe_settings (id INTEGER PRIMARY KEY, key TEXT, label TEXT, value REAL, help_text TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE clients (id INTEGER PRIMARY KEY, display_name TEXT, site_address TEXT, building_types TEXT, builder_name TEXT, builder_phone TEXT, builder_email TEXT, contractor_name TEXT, contractor_phone TEXT, contractor_email TEXT, designer_name TEXT, designer_phone TEXT, designer_email TEXT, developer_name TEXT, developer_phone TEXT, developer_email TEXT, current_stage TEXT, current_stage_completion INTEGER, work_activity_level TEXT, materials_status TEXT, builder_type TEXT, visible_bottlenecks TEXT, stories TEXT, square_footage TEXT, lot_type TEXT, neighborhood_type TEXT, architectural_complexity TEXT, current_bucket TEXT, follow_up_date TEXT, next_action_date TEXT, next_action_stage TEXT, latest_notes TEXT, last_observed_at TEXT, created_at TEXT, updated_at TEXT, number_of_units INTEGER, projected_flooring_date TEXT, assigned_flooring_date TEXT, wait_until_date TEXT, call_count INTEGER, missed_call_count INTEGER, last_called_at TEXT, next_appearance_date TEXT, call_urgency INTEGER, deleted_at TEXT, cpe_sync_status TEXT, cpe_last_synced_at TEXT, calling_contact_role TEXT, cpe_timeline TEXT, cpe_progression_anchor_at TEXT, cpe_progression_anchor_overall REAL, cpe_project_start_date TEXT, cpe_auto_progressed_at TEXT, assigned_user_id INTEGER, calling_cycle_started_at TEXT);
            CREATE TABLE client_notes (id INTEGER PRIMARY KEY, client_id INTEGER, user_id INTEGER, body TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE client_call_logs (id INTEGER PRIMARY KEY, client_id INTEGER, user_id INTEGER, called_at TEXT, answered INTEGER, transfer_option TEXT, notes TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE client_observations (id INTEGER PRIMARY KEY, client_id INTEGER, source TEXT, observed_stage TEXT, observed_stage_completion INTEGER, notes TEXT, observed_at TEXT, created_at TEXT, updated_at TEXT, corrected_by_user_id INTEGER, predicted_stage TEXT, predicted_stage_completion INTEGER, corrected_stage TEXT, corrected_stage_completion INTEGER);
            CREATE TABLE client_visits (id INTEGER PRIMARY KEY, client_id INTEGER, visited_at TEXT, outcome TEXT, notes TEXT, observed_stage TEXT, observed_stage_completion INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE client_transfers (id INTEGER PRIMARY KEY, client_id INTEGER, source TEXT, from_bucket TEXT, to_bucket TEXT, reason TEXT, transferred_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE client_photos (id INTEGER PRIMARY KEY, client_id INTEGER, path TEXT, original_name TEXT, uploaded_by_user_id INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE client_links (id INTEGER PRIMARY KEY, primary_client_id INTEGER, attached_client_id INTEGER, notes TEXT, sort_order INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cpe_prediction_runs (id INTEGER PRIMARY KEY, client_id INTEGER, assigned_by_user_id INTEGER, source TEXT, status TEXT, input_snapshot TEXT, settings_snapshot TEXT, stage_snapshot TEXT, multiplier_breakdown TEXT, total_multiplier REAL, current_overall_percent REAL, projected_days INTEGER, projected_flooring_date TEXT, assigned_flooring_date TEXT, timeline_snapshot TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunities (id INTEGER PRIMARY KEY, title TEXT, site_address TEXT, scope_summary TEXT, current_stage_key TEXT, status TEXT, estimate_value REAL, linked_client_id INTEGER, next_action_date TEXT, notes TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT);
            CREATE TABLE opportunity_contacts (id INTEGER PRIMARY KEY, opportunity_id INTEGER, role TEXT, name TEXT, phone TEXT, email TEXT, company TEXT, is_primary INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunity_samples (id INTEGER PRIMARY KEY, opportunity_id INTEGER, sample_type TEXT, status TEXT, requested_date TEXT, sent_date TEXT, approved_date TEXT, subcategory TEXT, notes TEXT, photo_path TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunity_measurements (id INTEGER PRIMARY KEY, opportunity_id INTEGER, appointment_date TEXT, status TEXT, measured_areas TEXT, dimensions_notes TEXT, notes TEXT, photo_path TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunity_tasks (id INTEGER PRIMARY KEY, opportunity_id INTEGER, title TEXT, notes TEXT, due_date TEXT, urgency TEXT, sort_order INTEGER, completed_at TEXT, completed_by_user_id INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunity_measurement_photos (id INTEGER PRIMARY KEY, opportunity_id INTEGER, path TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE opportunity_sample_photos (id INTEGER PRIMARY KEY, sample_id INTEGER, path TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE route_entry_imports (id INTEGER PRIMARY KEY, user_id INTEGER, filename TEXT, status TEXT, total_rows INTEGER, completed_rows INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE route_entry_import_rows (id INTEGER PRIMARY KEY, route_entry_import_id INTEGER, row_index INTEGER, prefill_payload TEXT, processed_at TEXT, skipped_at TEXT, client_id INTEGER, created_at TEXT, updated_at TEXT);
        ");

        $adminHash = Hash::make('legacyAdminPass!');
        $callerHash = Hash::make('callerPass!');

        $stmt = $pdo->prepare('INSERT INTO users (id, name, username, email, password, is_admin, module_access, is_hidden, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([1, 'Admin', 'admin', 'admin@example.com', $adminHash, 1, null, 0, '2026-01-01 00:00:00', '2026-01-01 00:00:00']);
        $stmt->execute([24, null, 'Western Caller', null, $callerHash, 0, '["calling_system"]', 0, '2026-01-02 00:00:00', '2026-01-02 00:00:00']);

        $pdo->exec("INSERT INTO cpe_settings (id, key, label, value) VALUES (1, 'total_project_days', 'Total Days', 210)");

        $pdo->exec("
            INSERT INTO clients (id, display_name, site_address, building_types, builder_name, builder_phone, current_stage, current_stage_completion, materials_status, current_bucket, next_action_date, latest_notes, number_of_units, projected_flooring_date, call_count, missed_call_count, cpe_sync_status, cpe_progression_anchor_overall, assigned_user_id, created_at, updated_at)
            VALUES (10, 'Oakwood Legacy Site', '14820 24 Ave, Surrey, BC', '[\"duplex\"]', 'Gurjot Gill', '604-555-0101', 'framing', 50, '[\"for_current_stage\"]', 'current_clients', '2026-12-10', 'Summary note on legacy client', 2, '2027-02-01', 2, 1, 'synced', 0.42, 1, '2026-06-01 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO clients (id, display_name, site_address, current_bucket, deleted_at, created_at, updated_at)
            VALUES (11, 'Archived Future Lot', '9910 152 St, Surrey, BC', 'future_jobs', '2026-07-01 09:00:00', '2026-05-01 10:00:00', '2026-07-01 09:00:00');

            INSERT INTO opportunities (id, title, site_address, scope_summary, current_stage_key, status, estimate_value, linked_client_id, next_action_date, notes, created_at, updated_at)
            VALUES (100, 'Oakwood Flooring Pkg', '14820 24 Ave, Surrey, BC', 'Engineered White Oak 2400 sqft', 'samples_selection', 'active', 62500, 10, '2026-12-12', 'Wants satin finish', '2026-06-02 10:00:00', '2026-06-06 10:00:00');

            INSERT INTO opportunities (id, title, site_address, scope_summary, current_stage_key, status, estimate_value, linked_client_id, next_action_date, notes, created_at, updated_at)
            VALUES (101, 'Standalone Showhome', '5500 Cambie St, Vancouver, BC', 'Full main floor LVP', 'lead_intake', 'active', 44000, NULL, '2026-12-15', 'Walk-in showroom lead', '2026-06-10 10:00:00', '2026-06-10 10:00:00');

            INSERT INTO opportunity_contacts (id, opportunity_id, role, name, phone, email, is_primary, created_at, updated_at)
            VALUES (1, 100, 'designer', 'Maya Lin', '604-555-7777', 'maya@studio.ca', 0, '2026-06-03 10:00:00', '2026-06-03 10:00:00');

            INSERT INTO opportunity_samples (id, opportunity_id, sample_type, status, requested_date, notes, created_at, updated_at)
            VALUES (50, 100, 'hardwood', 'sent', '2026-06-04', '3 oak boards', '2026-06-04 10:00:00', '2026-06-04 10:00:00');

            INSERT INTO opportunity_measurements (id, opportunity_id, appointment_date, status, measured_areas, notes, created_at, updated_at)
            VALUES (60, 100, '2026-06-08', 'scheduled', 'Main + Upper', 'Bring laser', '2026-06-05 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO opportunity_tasks (id, opportunity_id, title, notes, due_date, urgency, sort_order, created_at, updated_at)
            VALUES (70, 100, 'Confirm stair nosing color', 'Match treads', '2026-12-11', 'high', 1, '2026-06-05 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO opportunity_measurement_photos (id, opportunity_id, path, created_at, updated_at)
            VALUES (1, 100, 'measurement-photos/meas1.jpg', '2026-06-05 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO opportunity_sample_photos (id, sample_id, path, created_at, updated_at)
            VALUES (1, 50, 'sample-photos/samp1.jpg', '2026-06-05 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO client_notes (id, client_id, user_id, body, created_at, updated_at)
            VALUES (1, 10, 1, 'Met builder onsite at 9am', '2026-06-02 09:00:00', '2026-06-02 09:00:00');

            INSERT INTO client_call_logs (id, client_id, user_id, called_at, answered, transfer_option, notes, created_at, updated_at)
            VALUES (1, 10, 24, '2026-06-02 14:00:00', 1, 'current_clients', 'Answered and wants quote', '2026-06-02 14:00:00', '2026-06-02 14:00:00');

            INSERT INTO client_observations (id, client_id, source, observed_stage, observed_stage_completion, predicted_stage, corrected_stage, notes, observed_at, created_at, updated_at)
            VALUES (1, 10, 'stage_correction', 'framing', 50, 'foundation', 'framing', 'Framing underway', '2026-06-03 11:00:00', '2026-06-03 11:00:00', '2026-06-03 11:00:00');

            INSERT INTO client_visits (id, client_id, visited_at, outcome, notes, observed_stage, observed_stage_completion, created_at, updated_at)
            VALUES (1, 10, '2026-06-04 15:00:00', 'spoke_with_builder', 'Dropped off business card', 'framing', 75, '2026-06-04 15:00:00', '2026-06-04 15:00:00');

            INSERT INTO client_transfers (id, client_id, source, from_bucket, to_bucket, reason, transferred_at, created_at, updated_at)
            VALUES (1, 10, 'calling', 'calling_system', 'current_clients', 'Interested in flooring quote', '2026-06-02 14:05:00', '2026-06-02 14:05:00', '2026-06-02 14:05:00');

            INSERT INTO client_photos (id, client_id, path, original_name, uploaded_by_user_id, created_at, updated_at)
            VALUES (1, 10, 'client-photos/site1.jpg', 'front-view.jpg', 1, '2026-06-02 10:00:00', '2026-06-02 10:00:00');

            INSERT INTO cpe_prediction_runs (id, client_id, assigned_by_user_id, source, status, total_multiplier, current_overall_percent, projected_days, projected_flooring_date, created_at, updated_at)
            VALUES (1, 10, 1, 'sync', 'computed', 1.25, 0.42, 110, '2027-02-01', '2026-06-05 10:00:00', '2026-06-05 10:00:00');

            INSERT INTO route_entry_imports (id, user_id, filename, status, total_rows, completed_rows, created_at, updated_at)
            VALUES (1, 1, 'surrey-permits.csv', 'in_progress', 1, 0, '2026-06-10 08:00:00', '2026-06-10 08:00:00');

            INSERT INTO route_entry_import_rows (id, route_entry_import_id, row_index, prefill_payload, processed_at, skipped_at, client_id, created_at, updated_at)
            VALUES (1, 1, 0, '{\"display_name\":\"Queued Surrey Permit\",\"site_address\":\"16010 32 Ave, Surrey, BC\",\"builder_name\":\"Raj\",\"current_bucket\":\"calling_system\"}', NULL, NULL, NULL, '2026-06-10 08:00:00', '2026-06-10 08:00:00');
        ");
    }
}
