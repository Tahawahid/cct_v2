<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use Database\Seeders\CpeSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;

class LegacyMigrationService
{
    private const UNLINKED_OPP_LEGACY_OFFSET = 1_000_000;

    private const BUCKET_MAP = [
        'route_entry'          => 'entries',
        'entries'              => 'entries',
        'current_clients'      => 'current_clients',
        'calling_system'       => 'calling_system',
        'visit_in_person'      => 'visit_in_person',
        'wait_for_development' => 'wait_for_development',
        'future_jobs'          => 'future',
        'future'               => 'future',
        'completed'            => 'completed',
        'trashed'              => 'trashed',
    ];

    /**
     * Inspect legacy SQLite without writing anything to cct2.
     *
     * @return array<string, int>
     */
    public function inspectSource(string $sourceSqlitePath): array
    {
        $pdo = $this->openReadOnlySqlite($sourceSqlitePath);
        $tables = [
            'users',
            'clients',
            'client_notes',
            'client_call_logs',
            'client_observations',
            'client_visits',
            'client_transfers',
            'client_photos',
            'client_links',
            'cpe_prediction_runs',
            'opportunities',
            'opportunity_contacts',
            'opportunity_samples',
            'opportunity_measurements',
            'opportunity_tasks',
            'opportunity_measurement_photos',
            'opportunity_sample_photos',
            'route_entry_imports',
            'route_entry_import_rows',
        ];

        $counts = [];
        foreach ($tables as $table) {
            if ($this->hasTable($pdo, $table)) {
                $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn();
            } else {
                $counts[$table] = 0;
            }
        }

        return $counts;
    }

    /**
     * Execute full idempotent zero-loss migration from legacy cct SQLite + storage into cct2.
     *
     * @param  array{fresh?: bool, skip_media?: bool, skip_imports?: bool}  $options
     * @return array<string, int>
     */
    public function migrate(string $sourceSqlitePath, ?string $sourceStoragePath = null, array $options = []): array
    {
        $fresh = (bool) ($options['fresh'] ?? false);
        $skipMedia = (bool) ($options['skip_media'] ?? false);
        $skipImports = (bool) ($options['skip_imports'] ?? false);

        $pdo = $this->openReadOnlySqlite($sourceSqlitePath);

        if (! CpeStage::query()->exists()) {
            app(CpeSeeder::class)->run();
        }

        $stats = [
            'users'               => 0,
            'cpe_settings'        => 0,
            'clients'             => 0,
            'unlinked_opps_added' => 0,
            'contacts'            => 0,
            'notes'               => 0,
            'calls'               => 0,
            'observations'        => 0,
            'transfers'           => 0,
            'cpe_runs'            => 0,
            'samples'             => 0,
            'measurements'        => 0,
            'tasks'               => 0,
            'files'               => 0,
            'media_copied'        => 0,
            'media_missing'       => 0,
            'links'               => 0,
            'imports'             => 0,
            'import_rows'         => 0,
        ];

        DB::transaction(function () use ($pdo, $sourceStoragePath, $fresh, $skipMedia, $skipImports, &$stats): void {
            if ($fresh) {
                $this->wipeOperationalTables();
            }

            // 1. Users (preserve bcrypt hashes directly via DB::table)
            $userMap = $this->migrateUsers($pdo, $stats);

            // 2. CPE tuned settings
            $this->migrateCpeSettings($pdo, $stats);

            // 3. Clients + embedded contacts + latest_notes
            $clientMap = $this->migrateClients($pdo, $userMap, $stats);

            // 4. Flatten legacy opportunities directly onto unified Client (zero Opportunity table)
            $oppToClientMap = $this->migrateOpportunitiesIntoClients($pdo, $clientMap, $stats);

            // 5. Opportunity child entities -> Client child tables
            $this->migrateOpportunityContacts($pdo, $oppToClientMap, $stats);
            $sampleToClientMap = $this->migrateOpportunitySamples($pdo, $oppToClientMap, $sourceStoragePath, $skipMedia, $stats);
            $this->migrateOpportunityMeasurements($pdo, $oppToClientMap, $sourceStoragePath, $skipMedia, $stats);
            $this->migrateOpportunityTasks($pdo, $oppToClientMap, $userMap, $stats);
            $this->migrateOpportunityPhotos($pdo, $oppToClientMap, $sampleToClientMap, $sourceStoragePath, $skipMedia, $stats);

            // 6. Client history tables
            $this->migrateClientNotes($pdo, $clientMap, $userMap, $stats);
            $this->migrateClientCalls($pdo, $clientMap, $userMap, $stats);
            $this->migrateClientObservationsAndVisits($pdo, $clientMap, $userMap, $stats);
            $this->migrateClientTransfers($pdo, $clientMap, $stats);
            $this->migrateClientPhotos($pdo, $clientMap, $userMap, $sourceStoragePath, $skipMedia, $stats);
            $this->migrateClientLinks($pdo, $clientMap, $stats);
            $this->migrateCpePredictionRuns($pdo, $clientMap, $userMap, $stats);

            // 7. Legacy CSV Imports
            if (! $skipImports) {
                $this->migrateRouteEntryImports($pdo, $clientMap, $userMap, $stats);
            }
        });

        return $stats;
    }

    private function openReadOnlySqlite(string $path): PDO
    {
        if (! is_file($path)) {
            throw new RuntimeException("Legacy SQLite database not found at: {$path}");
        }

        $pdo = new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA query_only = ON;');

        return $pdo;
    }

    private function hasTable(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAll(PDO $pdo, string $table): array
    {
        if (! $this->hasTable($pdo, $table)) {
            return [];
        }

        return $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll();
    }

    private function wipeOperationalTables(): void
    {
        $tables = [
            'entry_import_rows',
            'entry_imports',
            'cpe_prediction_runs',
            'client_links',
            'client_transfers',
            'client_observations',
            'client_calls',
            'client_files',
            'client_notes',
            'client_contacts',
            'client_samples',
            'client_measurements',
            'client_tasks',
            'clients',
            'users',
        ];

        foreach ($tables as $table) {
            DB::table($table)->delete();
        }
    }

    /**
     * @param  array<string, int>  $stats
     * @return array<int, int>
     */
    private function migrateUsers(PDO $pdo, array &$stats): array
    {
        $userMap = [];

        foreach ($this->fetchAll($pdo, 'users') as $row) {
            $oldId = (int) $row['id'];
            $username = $this->cleanString($row['username'] ?? null);
            $email = $this->cleanString($row['email'] ?? null);
            $name = $this->cleanString($row['name'] ?? null) ?? $username ?? ('User '.$oldId);

            $existing = null;
            if ($username !== null) {
                $existing = DB::table('users')->whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->first();
            }
            if (! $existing && $email !== null) {
                $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
            }

            $moduleAccess = $this->decodeJson($row['module_access'] ?? null);
            $moduleAccessJson = is_array($moduleAccess)
                ? json_encode($this->normalizeLegacyModules($moduleAccess))
                : null;

            $payload = [
                'name'              => $name,
                'username'          => $username,
                'email'             => $email,
                'email_verified_at' => $row['email_verified_at'] ?? null,
                'password'          => $row['password'], // Already bcrypt-hashed in v1
                'remember_token'    => $row['remember_token'] ?? null,
                'is_admin'          => (bool) ($row['is_admin'] ?? false),
                'is_hidden'         => (bool) ($row['is_hidden'] ?? false),
                'module_access'     => $moduleAccessJson,
                'created_at'        => $row['created_at'] ?? now(),
                'updated_at'        => $row['updated_at'] ?? now(),
            ];

            if ($existing) {
                DB::table('users')->where('id', $existing->id)->update($payload);
                $userMap[$oldId] = (int) $existing->id;
            } else {
                $newId = (int) DB::table('users')->insertGetId($payload);
                $userMap[$oldId] = $newId;
            }

            $stats['users']++;
        }

        return $userMap;
    }

    /**
     * Normalize v1 module keys into v2 canonical module keys while keeping explicit permissions intact.
     *
     * @param  array<int, mixed>  $raw
     * @return list<string>
     */
    private function normalizeLegacyModules(array $raw): array
    {
        $map = [
            'dashboard'            => ['dashboard'],
            'quick_view'           => ['dashboard'],
            'route_entry'          => ['entries'],
            'entries'              => ['entries'],
            'clients'              => ['entries'],
            'sales_manager'        => ['sales_manager'],
            'current_clients'      => ['sales_manager'],
            'calling_system'       => ['calling_system'],
            'visit_in_person'      => ['visit_in_person'],
            'wait_for_development' => ['wait_for_development'],
            'future_clients'       => ['future_clients'],
            'future'               => ['future_clients'],
            'future_jobs'          => ['future_clients'],
            'trashed'              => ['trashed'],
            'cpe_settings'         => ['cpe_settings'],
        ];

        $out = [];
        foreach ($raw as $item) {
            $key = is_string($item) ? trim($item) : '';
            if (isset($map[$key])) {
                foreach ($map[$key] as $mapped) {
                    $out[] = $mapped;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function migrateCpeSettings(PDO $pdo, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'cpe_settings') as $row) {
            $key = $this->cleanString($row['key'] ?? null);
            if ($key === null || ! isset($row['value'])) {
                continue;
            }

            $updated = CpeSetting::query()->where('key', $key)->update([
                'value' => (float) $row['value'],
            ]);

            if ($updated) {
                $stats['cpe_settings']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     * @return array<int, int>
     */
    private function migrateClients(PDO $pdo, array $userMap, array &$stats): array
    {
        $clientMap = [];

        foreach ($this->fetchAll($pdo, 'clients') as $row) {
            $oldId = (int) $row['id'];
            $siteAddress = $this->cleanString($row['site_address'] ?? null);
            $bucket = self::BUCKET_MAP[$row['current_bucket'] ?? ''] ?? 'entries';
            $dueDate = $this->cleanDate($row['next_action_date'] ?? null)
                ?? $this->cleanDate($row['follow_up_date'] ?? null)
                ?? $this->cleanDate($row['next_appearance_date'] ?? null);

            $buildingType = $this->extractFirstNormalizedBuildingType($row['building_types'] ?? null);
            $materialsStatus = $this->extractFirstStringFromJsonOrScalar($row['materials_status'] ?? null);
            $bottlenecks = $this->decodeJson($row['visible_bottlenecks'] ?? null);
            $timeline = $this->decodeJson($row['cpe_timeline'] ?? null);

            $assignedUserId = isset($row['assigned_user_id']) ? ($userMap[(int) $row['assigned_user_id']] ?? null) : null;

            $payload = [
                'legacy_id'                      => $oldId,
                'name'                           => $this->cleanString($row['display_name'] ?? null),
                'site_address'                   => $siteAddress,
                'site_address_fingerprint'       => Client::addressFingerprint($siteAddress),
                'building_type'                  => $buildingType,
                'number_of_units'                => max(1, (int) ($row['number_of_units'] ?? 1)),
                'bucket'                         => $bucket,
                'due_date'                       => $dueDate,
                'due_stage_trigger'              => $this->cleanString($row['next_action_stage'] ?? null),
                'wait_until_date'                => $this->cleanDate($row['wait_until_date'] ?? null),
                'current_stage'                  => $this->cleanString($row['current_stage'] ?? null),
                'current_stage_completion'       => isset($row['current_stage_completion']) ? (int) $row['current_stage_completion'] : null,
                'work_activity_level'            => $this->cleanString($row['work_activity_level'] ?? null),
                'materials_status'               => $materialsStatus,
                'builder_type'                   => $this->cleanString($row['builder_type'] ?? null),
                'visible_bottlenecks'            => is_array($bottlenecks) ? json_encode(array_values($bottlenecks)) : null,
                'stories'                        => $this->cleanString($row['stories'] ?? null),
                'square_footage'                 => $this->cleanString($row['square_footage'] ?? null),
                'lot_type'                       => $this->cleanString($row['lot_type'] ?? null),
                'neighborhood_type'              => $this->cleanString($row['neighborhood_type'] ?? null),
                'architectural_complexity'       => $this->cleanString($row['architectural_complexity'] ?? null),
                'cpe_sync_status'                => $this->cleanString($row['cpe_sync_status'] ?? null) ?? 'not_required',
                'cpe_last_synced_at'             => $row['cpe_last_synced_at'] ?? null,
                'cpe_overall_percent'            => $row['cpe_progression_anchor_overall'] ?? null,
                'cpe_progression_anchor_at'      => $row['cpe_progression_anchor_at'] ?? null,
                'cpe_progression_anchor_overall' => $row['cpe_progression_anchor_overall'] ?? null,
                'cpe_project_start_date'         => $this->cleanDate($row['cpe_project_start_date'] ?? null),
                'projected_flooring_date'        => $this->cleanDate($row['projected_flooring_date'] ?? null),
                'assigned_flooring_date'         => $this->cleanDate($row['assigned_flooring_date'] ?? null),
                'cpe_timeline'                   => is_array($timeline) ? json_encode($timeline) : null,
                'cpe_auto_progressed_at'         => $row['cpe_auto_progressed_at'] ?? null,
                'last_observed_at'               => $row['last_observed_at'] ?? null,
                'sales_stage'                    => 'met_owner',
                'call_count'                     => (int) ($row['call_count'] ?? 0),
                'missed_call_count'              => (int) ($row['missed_call_count'] ?? 0),
                'call_urgency'                   => isset($row['call_urgency']) ? (int) $row['call_urgency'] : null,
                'last_called_at'                 => $row['last_called_at'] ?? null,
                'calling_cycle_started_at'       => $row['calling_cycle_started_at'] ?? null,
                'assigned_user_id'               => $assignedUserId,
                'created_at'                     => $row['created_at'] ?? now(),
                'updated_at'                     => $row['updated_at'] ?? now(),
                'deleted_at'                     => $row['deleted_at'] ?? null,
            ];

            $existing = DB::table('clients')->where('legacy_id', $oldId)->first();
            if ($existing) {
                DB::table('clients')->where('id', $existing->id)->update($payload);
                $newClientId = (int) $existing->id;
            } else {
                $newClientId = (int) DB::table('clients')->insertGetId($payload);
            }

            $clientMap[$oldId] = $newClientId;
            $stats['clients']++;

            // Extract embedded contact columns (builder, contractor, designer, developer)
            $preferredRole = $this->cleanString($row['calling_contact_role'] ?? null);
            $embeddedRoles = [
                'builder'    => ['builder_name', 'builder_phone', 'builder_email'],
                'contractor' => ['contractor_name', 'contractor_phone', 'contractor_email'],
                'designer'   => ['designer_name', 'designer_phone', 'designer_email'],
                'developer'  => ['developer_name', 'developer_phone', 'developer_email'],
            ];

            $sortOrder = 0;
            foreach ($embeddedRoles as $role => [$nameCol, $phoneCol, $emailCol]) {
                $cName = $this->cleanString($row[$nameCol] ?? null);
                $cPhone = $this->cleanString($row[$phoneCol] ?? null);
                $cEmail = $this->cleanString($row[$emailCol] ?? null);

                if ($cName === null && $cPhone === null && $cEmail === null) {
                    continue;
                }

                $isPrimary = ($preferredRole === $role) || ($preferredRole === null && $sortOrder === 0);
                if ($this->insertContactIfMissing($newClientId, $role, null, $cName, null, $cPhone, $cEmail, $isPrimary, $sortOrder, $row['created_at'] ?? null)) {
                    $stats['contacts']++;
                }
                $sortOrder++;
            }

            // Preserve latest_notes if non-empty
            $latestNote = $this->cleanString($row['latest_notes'] ?? null);
            if ($latestNote !== null) {
                if ($this->insertNoteIfMissing($newClientId, null, 'legacy_summary', $latestNote, $row['updated_at'] ?? $row['created_at'] ?? null)) {
                    $stats['notes']++;
                }
            }
        }

        return $clientMap;
    }

    /**
     * Flatten all legacy opportunities directly onto unified Client records (ZERO Opportunity table).
     *
     * @param  array<int, int>  $clientMap
     * @param  array<string, int>  $stats
     * @return array<int, int>  old_opportunity_id => new_client_id
     */
    private function migrateOpportunitiesIntoClients(PDO $pdo, array $clientMap, array &$stats): array
    {
        $oppToClientMap = [];

        foreach ($this->fetchAll($pdo, 'opportunities') as $opp) {
            $oldOppId = (int) $opp['id'];
            $linkedLegacyClientId = isset($opp['linked_client_id']) ? (int) $opp['linked_client_id'] : null;
            $salesStage = $this->mapOpportunityStage($opp['current_stage_key'] ?? null, $opp['status'] ?? null);
            $estimateVal = isset($opp['estimate_value']) && is_numeric($opp['estimate_value']) ? (float) $opp['estimate_value'] : null;
            $nextAction = $this->cleanDate($opp['next_action_date'] ?? null);

            $targetClientId = null;

            if ($linkedLegacyClientId !== null && isset($clientMap[$linkedLegacyClientId])) {
                $targetClientId = $clientMap[$linkedLegacyClientId];
                $current = DB::table('clients')->where('id', $targetClientId)->first();

                if ($current) {
                    $updates = [];
                    if ($estimateVal !== null && ($current->project_value === null || $estimateVal > (float) $current->project_value)) {
                        $updates['project_value'] = $estimateVal;
                    }
                    if ($salesStage !== 'met_owner' || $current->sales_stage === null) {
                        $updates['sales_stage'] = $salesStage;
                    }
                    if ($nextAction !== null && $current->due_date === null) {
                        $updates['due_date'] = $nextAction;
                    }
                    if ($current->name === null && filled($opp['title'] ?? null)) {
                        $updates['name'] = $this->cleanString($opp['title']);
                    }
                    if ($updates !== []) {
                        DB::table('clients')->where('id', $targetClientId)->update($updates);
                    }
                }
            } else {
                // Unlinked legacy opportunity: attach by address fingerprint if possible, else create unified Client
                $address = $this->cleanString($opp['site_address'] ?? null);
                $fingerprint = Client::addressFingerprint($address);
                $syntheticLegacyId = self::UNLINKED_OPP_LEGACY_OFFSET + $oldOppId;

                $existing = DB::table('clients')->where('legacy_id', $syntheticLegacyId)->first();
                if (! $existing && $fingerprint !== null) {
                    $existing = DB::table('clients')
                        ->where('site_address_fingerprint', $fingerprint)
                        ->whereNull('deleted_at')
                        ->first();
                }

                if ($existing) {
                    $targetClientId = (int) $existing->id;
                    $updates = [];
                    if ($estimateVal !== null && ($existing->project_value === null || $estimateVal > (float) $existing->project_value)) {
                        $updates['project_value'] = $estimateVal;
                    }
                    if ($updates !== []) {
                        DB::table('clients')->where('id', $targetClientId)->update($updates);
                    }
                } else {
                    $statusBucket = match ($opp['status'] ?? 'active') {
                        'completed' => 'completed',
                        'lost'      => 'trashed',
                        'parked'    => 'future',
                        default     => 'current_clients',
                    };

                    $targetClientId = (int) DB::table('clients')->insertGetId([
                        'legacy_id'                => $syntheticLegacyId,
                        'name'                     => $this->cleanString($opp['title'] ?? null) ?? 'Migrated Lead #'.$oldOppId,
                        'site_address'             => $address,
                        'site_address_fingerprint' => $fingerprint,
                        'bucket'                   => $statusBucket,
                        'sales_stage'              => $salesStage,
                        'project_value'            => $estimateVal,
                        'due_date'                 => $nextAction,
                        'cpe_sync_status'          => 'not_required',
                        'number_of_units'          => 1,
                        'call_count'               => 0,
                        'missed_call_count'        => 0,
                        'created_at'               => $opp['created_at'] ?? now(),
                        'updated_at'               => $opp['updated_at'] ?? now(),
                        'deleted_at'               => $opp['deleted_at'] ?? null,
                    ]);
                    $stats['unlinked_opps_added']++;
                }
            }

            $oppToClientMap[$oldOppId] = $targetClientId;

            // Preserve scope_summary and notes as shared client notes
            $noteParts = array_filter([
                $this->cleanString($opp['scope_summary'] ?? null) ? 'Scope: '.$this->cleanString($opp['scope_summary']) : null,
                $this->cleanString($opp['notes'] ?? null),
            ]);
            if ($noteParts !== []) {
                $combined = implode("\n\n", $noteParts);
                if ($this->insertNoteIfMissing($targetClientId, null, 'sales_manager', $combined, $opp['updated_at'] ?? $opp['created_at'] ?? null)) {
                    $stats['notes']++;
                }
            }
        }

        return $oppToClientMap;
    }

    /**
     * @param  array<int, int>  $oppToClientMap
     * @param  array<string, int>  $stats
     */
    private function migrateOpportunityContacts(PDO $pdo, array $oppToClientMap, array &$stats): void
    {
        $validRoles = array_keys(config('cct.contact_roles', []));

        foreach ($this->fetchAll($pdo, 'opportunity_contacts') as $row) {
            $clientId = $oppToClientMap[(int) ($row['opportunity_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $rawRole = mb_strtolower((string) ($row['role'] ?? 'other'));
            $role = in_array($rawRole, $validRoles, true) ? $rawRole : 'other';
            $roleLabel = $role === 'other' ? $this->cleanString($row['role'] ?? null) : null;

            if ($this->insertContactIfMissing(
                $clientId,
                $role,
                $roleLabel,
                $this->cleanString($row['name'] ?? null),
                $this->cleanString($row['company'] ?? null),
                $this->cleanString($row['phone'] ?? null),
                $this->cleanString($row['email'] ?? null),
                (bool) ($row['is_primary'] ?? false),
                50,
                $row['created_at'] ?? null
            )) {
                $stats['contacts']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $oppToClientMap
     * @param  array<string, int>  $stats
     * @return array<int, int>  old_sample_id => new_client_id
     */
    private function migrateOpportunitySamples(PDO $pdo, array $oppToClientMap, ?string $sourceStoragePath, bool $skipMedia, array &$stats): array
    {
        $sampleToClientMap = [];

        foreach ($this->fetchAll($pdo, 'opportunity_samples') as $row) {
            $clientId = $oppToClientMap[(int) ($row['opportunity_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $sampleToClientMap[(int) $row['id']] = $clientId;

            $type = $this->cleanString($row['sample_type'] ?? null) ?? 'flooring';
            $subcategory = $this->cleanString($row['subcategory'] ?? null);
            $status = $this->cleanString($row['status'] ?? null) ?? 'requested';
            $notes = $this->cleanString($row['notes'] ?? null);

            $exists = DB::table('client_samples')
                ->where('client_id', $clientId)
                ->where('type', $type)
                ->where('status', $status)
                ->where('created_at', $row['created_at'] ?? null)
                ->exists();

            if (! $exists) {
                DB::table('client_samples')->insert([
                    'client_id'      => $clientId,
                    'type'           => $type,
                    'subcategory'    => $subcategory,
                    'status'         => $status,
                    'requested_date' => $this->cleanDate($row['requested_date'] ?? null),
                    'sent_date'      => $this->cleanDate($row['sent_date'] ?? null),
                    'approved_date'  => $this->cleanDate($row['approved_date'] ?? null),
                    'notes'          => $notes,
                    'created_at'     => $row['created_at'] ?? now(),
                    'updated_at'     => $row['updated_at'] ?? now(),
                ]);
                $stats['samples']++;
            }

            $photoPath = $this->cleanString($row['photo_path'] ?? null);
            if ($photoPath !== null) {
                $this->recordAndCopyFile($clientId, null, 'sample', $photoPath, basename($photoPath), $sourceStoragePath, $skipMedia, $row['created_at'] ?? null, $stats);
            }
        }

        return $sampleToClientMap;
    }

    /**
     * @param  array<int, int>  $oppToClientMap
     * @param  array<string, int>  $stats
     */
    private function migrateOpportunityMeasurements(PDO $pdo, array $oppToClientMap, ?string $sourceStoragePath, bool $skipMedia, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'opportunity_measurements') as $row) {
            $clientId = $oppToClientMap[(int) ($row['opportunity_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $combinedNotes = implode("\n", array_filter([
                $this->cleanString($row['measured_areas'] ?? null) ? 'Areas: '.$this->cleanString($row['measured_areas']) : null,
                $this->cleanString($row['dimensions_notes'] ?? null) ? 'Dimensions: '.$this->cleanString($row['dimensions_notes']) : null,
                $this->cleanString($row['notes'] ?? null),
            ]));

            $exists = DB::table('client_measurements')
                ->where('client_id', $clientId)
                ->where('created_at', $row['created_at'] ?? null)
                ->exists();

            if (! $exists) {
                DB::table('client_measurements')->insert([
                    'client_id'      => $clientId,
                    'scheduled_date' => $this->cleanDate($row['appointment_date'] ?? null),
                    'status'         => $this->cleanString($row['status'] ?? null) ?? 'pending',
                    'notes'          => $combinedNotes !== '' ? $combinedNotes : null,
                    'created_at'     => $row['created_at'] ?? now(),
                    'updated_at'     => $row['updated_at'] ?? now(),
                ]);
                $stats['measurements']++;
            }

            $photoPath = $this->cleanString($row['photo_path'] ?? null);
            if ($photoPath !== null) {
                $this->recordAndCopyFile($clientId, null, 'measurement', $photoPath, basename($photoPath), $sourceStoragePath, $skipMedia, $row['created_at'] ?? null, $stats);
            }
        }
    }

    /**
     * @param  array<int, int>  $oppToClientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateOpportunityTasks(PDO $pdo, array $oppToClientMap, array $userMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'opportunity_tasks') as $row) {
            $clientId = $oppToClientMap[(int) ($row['opportunity_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $title = $this->cleanString($row['title'] ?? null) ?? 'Task';
            $exists = DB::table('client_tasks')
                ->where('client_id', $clientId)
                ->where('title', $title)
                ->where('created_at', $row['created_at'] ?? null)
                ->exists();

            if (! $exists) {
                DB::table('client_tasks')->insert([
                    'client_id'        => $clientId,
                    'assigned_user_id' => isset($row['completed_by_user_id']) ? ($userMap[(int) $row['completed_by_user_id']] ?? null) : null,
                    'title'            => $title,
                    'description'      => $this->cleanString($row['notes'] ?? null),
                    'urgency'          => $this->cleanString($row['urgency'] ?? null) ?? 'medium',
                    'due_date'         => $this->cleanDate($row['due_date'] ?? null),
                    'completed_at'     => $row['completed_at'] ?? null,
                    'sort_order'       => (int) ($row['sort_order'] ?? 0),
                    'created_at'       => $row['created_at'] ?? now(),
                    'updated_at'       => $row['updated_at'] ?? now(),
                ]);
                $stats['tasks']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $oppToClientMap
     * @param  array<int, int>  $sampleToClientMap
     * @param  array<string, int>  $stats
     */
    private function migrateOpportunityPhotos(PDO $pdo, array $oppToClientMap, array $sampleToClientMap, ?string $sourceStoragePath, bool $skipMedia, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'opportunity_measurement_photos') as $row) {
            $clientId = $oppToClientMap[(int) ($row['opportunity_id'] ?? 0)] ?? null;
            $path = $this->cleanString($row['path'] ?? null);
            if (! $clientId || $path === null) {
                continue;
            }
            $this->recordAndCopyFile($clientId, null, 'measurement', $path, basename($path), $sourceStoragePath, $skipMedia, $row['created_at'] ?? null, $stats);
        }

        foreach ($this->fetchAll($pdo, 'opportunity_sample_photos') as $row) {
            $clientId = $sampleToClientMap[(int) ($row['sample_id'] ?? 0)] ?? null;
            $path = $this->cleanString($row['path'] ?? null);
            if (! $clientId || $path === null) {
                continue;
            }
            $this->recordAndCopyFile($clientId, null, 'sample', $path, basename($path), $sourceStoragePath, $skipMedia, $row['created_at'] ?? null, $stats);
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientNotes(PDO $pdo, array $clientMap, array $userMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_notes') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            $body = $this->cleanString($row['body'] ?? null);
            if (! $clientId || $body === null) {
                continue;
            }

            $userId = isset($row['user_id']) ? ($userMap[(int) $row['user_id']] ?? null) : null;
            if ($this->insertNoteIfMissing($clientId, $userId, 'general', $body, $row['created_at'] ?? null)) {
                $stats['notes']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientCalls(PDO $pdo, array $clientMap, array $userMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_call_logs') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $calledAt = $row['called_at'] ?? $row['created_at'] ?? now();
            $exists = DB::table('client_calls')
                ->where('client_id', $clientId)
                ->where('called_at', $calledAt)
                ->where('answered', (bool) ($row['answered'] ?? false))
                ->exists();

            if (! $exists) {
                DB::table('client_calls')->insert([
                    'client_id'  => $clientId,
                    'user_id'    => isset($row['user_id']) ? ($userMap[(int) $row['user_id']] ?? null) : null,
                    'direction'  => 'outbound',
                    'answered'   => (bool) ($row['answered'] ?? false),
                    'outcome'    => $this->cleanString($row['transfer_option'] ?? null),
                    'notes'      => $this->cleanString($row['notes'] ?? null),
                    'called_at'  => $calledAt,
                    'created_at' => $row['created_at'] ?? $calledAt,
                    'updated_at' => $row['updated_at'] ?? $calledAt,
                ]);
                $stats['calls']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientObservationsAndVisits(PDO $pdo, array $clientMap, array $userMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_observations') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $observedAt = $row['observed_at'] ?? $row['created_at'] ?? now();
            $source = $this->cleanString($row['source'] ?? null) ?? 'entry';
            if (filled($row['corrected_stage'] ?? null) && $source !== 'stage_correction') {
                $source = 'stage_correction';
            }

            $exists = DB::table('client_observations')
                ->where('client_id', $clientId)
                ->where('observed_at', $observedAt)
                ->where('source', $source)
                ->exists();

            if (! $exists) {
                DB::table('client_observations')->insert([
                    'client_id'                  => $clientId,
                    'user_id'                    => isset($row['corrected_by_user_id']) ? ($userMap[(int) $row['corrected_by_user_id']] ?? null) : null,
                    'source'                     => $source,
                    'observed_at'                => $observedAt,
                    'predicted_stage'            => $this->cleanString($row['predicted_stage'] ?? null),
                    'predicted_stage_completion' => isset($row['predicted_stage_completion']) ? (int) $row['predicted_stage_completion'] : null,
                    'observed_stage'             => $this->cleanString($row['corrected_stage'] ?? null) ?? $this->cleanString($row['observed_stage'] ?? null),
                    'observed_stage_completion'  => isset($row['corrected_stage_completion'])
                        ? (int) $row['corrected_stage_completion']
                        : (isset($row['observed_stage_completion']) ? (int) $row['observed_stage_completion'] : null),
                    'notes'                      => $this->cleanString($row['notes'] ?? null),
                    'created_at'                 => $row['created_at'] ?? $observedAt,
                    'updated_at'                 => $row['updated_at'] ?? $observedAt,
                ]);
                $stats['observations']++;
            }
        }

        // Legacy client_visits -> observations (source=visit) + shared notes
        foreach ($this->fetchAll($pdo, 'client_visits') as $visit) {
            $clientId = $clientMap[(int) ($visit['client_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $visitedAt = $visit['visited_at'] ?? $visit['created_at'] ?? now();
            $exists = DB::table('client_observations')
                ->where('client_id', $clientId)
                ->where('observed_at', $visitedAt)
                ->where('source', 'visit')
                ->exists();

            if (! $exists) {
                DB::table('client_observations')->insert([
                    'client_id'                 => $clientId,
                    'source'                    => 'visit',
                    'observed_at'               => $visitedAt,
                    'observed_stage'            => $this->cleanString($visit['observed_stage'] ?? null),
                    'observed_stage_completion' => isset($visit['observed_stage_completion']) ? (int) $visit['observed_stage_completion'] : null,
                    'notes'                     => $this->cleanString($visit['notes'] ?? null),
                    'created_at'                => $visit['created_at'] ?? $visitedAt,
                    'updated_at'                => $visit['updated_at'] ?? $visitedAt,
                ]);
                $stats['observations']++;
            }

            $vNote = $this->cleanString($visit['notes'] ?? null);
            if ($vNote !== null) {
                if ($this->insertNoteIfMissing($clientId, null, 'visit_in_person', $vNote, $visitedAt)) {
                    $stats['notes']++;
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientTransfers(PDO $pdo, array $clientMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_transfers') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $transferredAt = $row['transferred_at'] ?? $row['created_at'] ?? now();
            $fromBucket = isset($row['from_bucket']) ? (self::BUCKET_MAP[$row['from_bucket']] ?? $row['from_bucket']) : null;
            $toBucket = self::BUCKET_MAP[$row['to_bucket'] ?? ''] ?? ($row['to_bucket'] ?? 'entries');

            $exists = DB::table('client_transfers')
                ->where('client_id', $clientId)
                ->where('transferred_at', $transferredAt)
                ->where('to_bucket', $toBucket)
                ->exists();

            if (! $exists) {
                DB::table('client_transfers')->insert([
                    'client_id'      => $clientId,
                    'from_bucket'    => $fromBucket,
                    'to_bucket'      => $toBucket,
                    'source'         => $this->cleanString($row['source'] ?? null) ?? 'manual',
                    'reason'         => $this->cleanString($row['reason'] ?? null),
                    'transferred_at' => $transferredAt,
                    'created_at'     => $row['created_at'] ?? $transferredAt,
                    'updated_at'     => $row['updated_at'] ?? $transferredAt,
                ]);
                $stats['transfers']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientPhotos(PDO $pdo, array $clientMap, array $userMap, ?string $sourceStoragePath, bool $skipMedia, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_photos') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            $path = $this->cleanString($row['path'] ?? null);
            if (! $clientId || $path === null) {
                continue;
            }

            $userId = isset($row['uploaded_by_user_id']) ? ($userMap[(int) $row['uploaded_by_user_id']] ?? null) : null;
            $origName = $this->cleanString($row['original_name'] ?? null) ?? basename($path);

            $this->recordAndCopyFile($clientId, $userId, 'site', $path, $origName, $sourceStoragePath, $skipMedia, $row['created_at'] ?? null, $stats);
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<string, int>  $stats
     */
    private function migrateClientLinks(PDO $pdo, array $clientMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'client_links') as $row) {
            $primaryId = $clientMap[(int) ($row['primary_client_id'] ?? 0)] ?? null;
            $attachedId = $clientMap[(int) ($row['attached_client_id'] ?? 0)] ?? null;
            if (! $primaryId || ! $attachedId || $primaryId === $attachedId) {
                continue;
            }

            $exists = DB::table('client_links')
                ->where('primary_client_id', $primaryId)
                ->where('attached_client_id', $attachedId)
                ->exists();

            if (! $exists) {
                DB::table('client_links')->insert([
                    'primary_client_id'  => $primaryId,
                    'attached_client_id' => $attachedId,
                    'notes'              => $this->cleanString($row['notes'] ?? null),
                    'sort_order'         => (int) ($row['sort_order'] ?? 0),
                    'created_at'         => $row['created_at'] ?? now(),
                    'updated_at'         => $row['updated_at'] ?? now(),
                ]);
                $stats['links']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateCpePredictionRuns(PDO $pdo, array $clientMap, array $userMap, array &$stats): void
    {
        foreach ($this->fetchAll($pdo, 'cpe_prediction_runs') as $row) {
            $clientId = $clientMap[(int) ($row['client_id'] ?? 0)] ?? null;
            if (! $clientId) {
                continue;
            }

            $createdAt = $row['created_at'] ?? now();
            $exists = DB::table('cpe_prediction_runs')
                ->where('client_id', $clientId)
                ->where('created_at', $createdAt)
                ->where('source', $row['source'] ?? 'sync')
                ->exists();

            if (! $exists) {
                $totalMultiplier = is_numeric($row['total_multiplier'] ?? null) ? (float) $row['total_multiplier'] : 1.0;
                $projectedDays = is_numeric($row['projected_days'] ?? null) ? (int) $row['projected_days'] : 0;
                $overallPct = is_numeric($row['current_overall_percent'] ?? null) ? (float) $row['current_overall_percent'] : 0.0;
                $projectedDate = $this->cleanDate($row['projected_flooring_date'] ?? null)
                    ?? $this->cleanDate($row['assigned_flooring_date'] ?? null)
                    ?? substr((string) $createdAt, 0, 10);

                $settingsDecoded = $this->decodeJson($row['settings_snapshot'] ?? null);
                $baseDays = is_array($settingsDecoded) && isset($settingsDecoded['total_project_days'])
                    ? (float) $settingsDecoded['total_project_days']
                    : 196.0;
                $totalScaledDays = (int) round($baseDays * $totalMultiplier);

                DB::table('cpe_prediction_runs')->insert([
                    'client_id'               => $clientId,
                    'user_id'                 => isset($row['assigned_by_user_id']) ? ($userMap[(int) $row['assigned_by_user_id']] ?? null) : null,
                    'source'                  => $this->cleanString($row['source'] ?? null) ?? 'sync',
                    'input_snapshot'          => $this->ensureJsonString($row['input_snapshot'] ?? null, '{}'),
                    'settings_snapshot'       => $this->ensureJsonString($row['settings_snapshot'] ?? null, '{}'),
                    'multiplier_breakdown'    => $this->ensureJsonString($row['multiplier_breakdown'] ?? null, '[]'),
                    'total_multiplier'        => $totalMultiplier,
                    'current_overall_percent' => $overallPct,
                    'projected_days'          => $projectedDays,
                    'total_scaled_days'       => $totalScaledDays,
                    'projected_flooring_date' => $projectedDate,
                    'timeline'                => $this->ensureNullableJsonString($row['timeline_snapshot'] ?? null),
                    'created_at'              => $createdAt,
                    'updated_at'              => $row['updated_at'] ?? $createdAt,
                ]);
                $stats['cpe_runs']++;
            }
        }
    }

    /**
     * @param  array<int, int>  $clientMap
     * @param  array<int, int>  $userMap
     * @param  array<string, int>  $stats
     */
    private function migrateRouteEntryImports(PDO $pdo, array $clientMap, array $userMap, array &$stats): void
    {
        $importMap = [];

        foreach ($this->fetchAll($pdo, 'route_entry_imports') as $imp) {
            $oldImpId = (int) $imp['id'];
            $filename = $this->cleanString($imp['filename'] ?? null) ?? ('legacy-import-'.$oldImpId.'.csv');
            $createdAt = $imp['created_at'] ?? now();

            $existing = DB::table('entry_imports')
                ->where('original_filename', $filename)
                ->where('created_at', $createdAt)
                ->first();

            if ($existing) {
                $importMap[$oldImpId] = (int) $existing->id;
            } else {
                $newImpId = (int) DB::table('entry_imports')->insertGetId([
                    'user_id'           => isset($imp['user_id']) ? ($userMap[(int) $imp['user_id']] ?? null) : null,
                    'original_filename' => $filename,
                    'total_rows'        => (int) ($imp['total_rows'] ?? 0),
                    'processed_rows'    => (int) ($imp['completed_rows'] ?? 0),
                    'skipped_rows'      => 0,
                    'status'            => $this->cleanString($imp['status'] ?? null) ?? 'queued',
                    'created_at'        => $createdAt,
                    'updated_at'        => $imp['updated_at'] ?? $createdAt,
                ]);
                $importMap[$oldImpId] = $newImpId;
                $stats['imports']++;
            }
        }

        foreach ($this->fetchAll($pdo, 'route_entry_import_rows') as $row) {
            $newImportId = $importMap[(int) ($row['route_entry_import_id'] ?? 0)] ?? null;
            if (! $newImportId) {
                continue;
            }

            $rowNumber = (int) ($row['row_index'] ?? 0) + 2;
            $exists = DB::table('entry_import_rows')
                ->where('entry_import_id', $newImportId)
                ->where('row_number', $rowNumber)
                ->exists();

            if ($exists) {
                continue;
            }

            $prefill = $this->decodeJson($row['prefill_payload'] ?? null);
            $normalized = is_array($prefill) ? $this->normalizeLegacyImportRow($prefill) : [];

            $status = 'pending';
            if (filled($row['processed_at'] ?? null)) {
                $status = 'saved';
            } elseif (filled($row['skipped_at'] ?? null)) {
                $status = 'skipped';
            }

            $mappedClientId = isset($row['client_id']) ? ($clientMap[(int) $row['client_id']] ?? null) : null;

            DB::table('entry_import_rows')->insert([
                'entry_import_id' => $newImportId,
                'row_number'      => $rowNumber,
                'raw_data'        => json_encode(is_array($prefill) ? $prefill : []),
                'normalized_data' => json_encode($normalized),
                'status'          => $status,
                'client_id'       => $mappedClientId,
                'processed_at'    => $row['processed_at'] ?? null,
                'skipped_at'      => $row['skipped_at'] ?? null,
                'created_at'      => $row['created_at'] ?? now(),
                'updated_at'      => $row['updated_at'] ?? now(),
            ]);
            $stats['import_rows']++;
        }
    }

    /**
     * @param  array<string, mixed>  $prefill
     * @return array<string, mixed>
     */
    private function normalizeLegacyImportRow(array $prefill): array
    {
        $contacts = [];
        foreach (['builder', 'contractor', 'developer', 'designer', 'owner'] as $role) {
            $cName = $this->cleanString($prefill[$role.'_name'] ?? null);
            $cPhone = $this->cleanString($prefill[$role.'_phone'] ?? null);
            $cEmail = $this->cleanString($prefill[$role.'_email'] ?? null);
            if ($cName !== null || $cPhone !== null || $cEmail !== null) {
                $contacts[] = [
                    'role'       => $role,
                    'role_label' => null,
                    'name'       => $cName,
                    'phone'      => $cPhone,
                    'email'      => $cEmail,
                ];
            }
        }

        $bucket = self::BUCKET_MAP[$prefill['current_bucket'] ?? $prefill['bucket'] ?? ''] ?? 'entries';

        return array_filter([
            'name'          => $this->cleanString($prefill['display_name'] ?? $prefill['name'] ?? null),
            'site_address'  => $this->cleanString($prefill['site_address'] ?? null),
            'building_type' => $this->extractFirstNormalizedBuildingType($prefill['building_types'] ?? $prefill['building_type'] ?? null),
            'current_stage' => $this->cleanString($prefill['current_stage'] ?? null),
            'bucket'        => $bucket,
            'notes'         => $this->cleanString($prefill['notes'] ?? $prefill['latest_notes'] ?? null),
            'contacts'      => $contacts !== [] ? $contacts : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function recordAndCopyFile(
        int $clientId,
        ?int $userId,
        string $category,
        string $relativePath,
        string $originalName,
        ?string $sourceStoragePath,
        bool $skipMedia,
        mixed $createdAt,
        array &$stats
    ): void {
        $cleanRel = ltrim(str_replace('\\', '/', $relativePath), '/');
        $sizeBytes = null;
        $mimeType = null;

        if (! $skipMedia && $sourceStoragePath !== null) {
            $src = rtrim($sourceStoragePath, '/\\').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
            $dest = storage_path('app/public/'.str_replace('/', DIRECTORY_SEPARATOR, $cleanRel));

            if (is_file($src)) {
                $sizeBytes = filesize($src) ?: null;
                $mimeType = @mime_content_type($src) ?: null;
                $destDir = dirname($dest);
                if (! is_dir($destDir)) {
                    File::makeDirectory($destDir, 0755, true);
                }
                if (! is_file($dest) || filesize($dest) !== filesize($src)) {
                    File::copy($src, $dest);
                    $stats['media_copied']++;
                }
            } else {
                $stats['media_missing']++;
            }
        }

        $exists = DB::table('client_files')
            ->where('client_id', $clientId)
            ->where('path', $cleanRel)
            ->exists();

        if (! $exists) {
            DB::table('client_files')->insert([
                'client_id'           => $clientId,
                'uploaded_by_user_id' => $userId,
                'category'            => $category,
                'path'                => $cleanRel,
                'original_name'       => $originalName,
                'mime_type'           => $mimeType,
                'size_bytes'          => $sizeBytes,
                'created_at'          => $createdAt ?? now(),
                'updated_at'          => $createdAt ?? now(),
            ]);
            $stats['files']++;
        }
    }

    private function insertContactIfMissing(
        int $clientId,
        string $role,
        ?string $roleLabel,
        ?string $name,
        ?string $company,
        ?string $phone,
        ?string $email,
        bool $isPrimary,
        int $sortOrder,
        mixed $createdAt
    ): bool {
        $q = DB::table('client_contacts')->where('client_id', $clientId)->where('role', $role);
        if ($phone !== null) {
            $q->where('phone', $phone);
        } elseif ($email !== null) {
            $q->where('email', $email);
        } elseif ($name !== null) {
            $q->where('name', $name);
        }

        if ($q->exists()) {
            return false;
        }

        DB::table('client_contacts')->insert([
            'client_id'  => $clientId,
            'role'       => $role,
            'role_label' => $roleLabel,
            'name'       => $name,
            'company'    => $company,
            'phone'      => $phone,
            'email'      => $email,
            'is_primary' => $isPrimary,
            'sort_order' => $sortOrder,
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ]);

        return true;
    }

    private function insertNoteIfMissing(
        int $clientId,
        ?int $userId,
        string $context,
        string $body,
        mixed $createdAt
    ): bool {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return false;
        }

        $exists = DB::table('client_notes')
            ->where('client_id', $clientId)
            ->where('body', $trimmed)
            ->exists();

        if ($exists) {
            return false;
        }

        DB::table('client_notes')->insert([
            'client_id'  => $clientId,
            'user_id'    => $userId,
            'context'    => $context,
            'body'       => $trimmed,
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ]);

        return true;
    }

    private function mapOpportunityStage(?string $stageKey, ?string $status): string
    {
        if ($status === 'completed') {
            return 'follow_up';
        }

        return match ($stageKey) {
            'samples_selection', 'measurements_technical_readiness' => 'estimation',
            'order_installation_handoff'                            => 'installation',
            default                                                 => 'met_owner',
        };
    }

    private function extractFirstNormalizedBuildingType(mixed $raw): ?string
    {
        $val = $this->extractFirstStringFromJsonOrScalar($raw);
        if ($val === null) {
            return null;
        }

        $lower = mb_strtolower($val);

        return match ($lower) {
            'duplex', 'fourplex', 'triplex' => 'multiplex',
            default                         => $lower,
        };
    }

    private function extractFirstStringFromJsonOrScalar(mixed $raw): ?string
    {
        if (is_array($raw)) {
            foreach ($raw as $item) {
                $clean = $this->cleanString($item);
                if ($clean !== null) {
                    return $clean;
                }
            }

            return null;
        }

        $str = $this->cleanString($raw);
        if ($str === null) {
            return null;
        }

        if (str_starts_with($str, '[')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return $this->extractFirstStringFromJsonOrScalar($decoded);
            }
        }

        return $str;
    }

    private function ensureJsonString(mixed $raw, string $default): string
    {
        $decoded = $this->decodeJson($raw);

        return is_array($decoded) ? json_encode($decoded) : $default;
    }

    private function ensureNullableJsonString(mixed $raw): ?string
    {
        $decoded = $this->decodeJson($raw);

        return is_array($decoded) ? json_encode($decoded) : null;
    }

    private function decodeJson(mixed $raw): mixed
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return json_decode($raw, true);
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function cleanDate(mixed $value): ?string
    {
        $str = $this->cleanString($value);
        if ($str === null) {
            return null;
        }

        return substr($str, 0, 10);
    }
}
