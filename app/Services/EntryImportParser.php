<?php

namespace App\Services;

use App\Models\CpeStage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

class EntryImportParser
{
    /**
     * Canonical dummy CSV template headers & sample rows.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function sampleTemplate(): array
    {
        return [
            'headers' => [
                'client_name',
                'site_address',
                'building_type',
                'number_of_units',
                'contact_role',
                'contact_custom_role',
                'contact_name',
                'contact_phone',
                'contact_email',
                'contact_2_role',
                'contact_2_name',
                'contact_2_phone',
                'contact_2_email',
                'current_stage',
                'stage_completion',
                'work_activity',
                'builder_type',
                'stories',
                'square_footage',
                'destination',
                'due_date',
                'wait_months',
                'notes',
            ],
            'rows' => [
                [
                    'Oakwood Custom Home',
                    '14820 24 Ave, Surrey, BC',
                    'SFD',
                    '1',
                    'Builder',
                    '',
                    'Gurjot Gill',
                    '604-555-0142',
                    'gurjot@oakwoodbuild.ca',
                    'Designer',
                    'Maya Lin',
                    '778-555-0190',
                    'maya@lindesign.ca',
                    'Framing',
                    '50',
                    'High',
                    'Established Builder',
                    'Standard 2-story',
                    '2500-3500',
                    'Current Clients',
                    now()->addDays(5)->toDateString(),
                    '',
                    'Builder interested in engineered white oak across main floor.',
                ],
                [
                    'Burnaby Heights Duplex',
                    '6120 Grant St, Burnaby, BC',
                    'Multiplex',
                    '2',
                    'Developer',
                    '',
                    'Ray Sandhu',
                    '604-555-0288',
                    'ray@heightsdev.ca',
                    '',
                    '',
                    '',
                    '',
                    'Drywall',
                    '25',
                    'Medium',
                    'Small Builder',
                    '3-story',
                    '3500-5000',
                    'Calling System',
                    now()->addDays(2)->toDateString(),
                    '',
                    'Try calling before noon. 2 units need flooring quote.',
                ],
                [
                    'White Rock Waterfront Villa',
                    '15410 Marine Dr, White Rock, BC',
                    'SFD',
                    '1',
                    'Other',
                    'Project Architect',
                    'Elena Vance',
                    '778-555-0344',
                    'elena@vancearch.ca',
                    '',
                    '',
                    '',
                    '',
                    'Windows',
                    '75',
                    'Medium',
                    'Luxury / Custom Builder',
                    '3-story',
                    '5000-7000',
                    'Visit in Person',
                    now()->addWeek()->toDateString(),
                    '',
                    'Drop off herringbone sample board on next route.',
                ],
                [
                    'Richmond Cleared Lot',
                    '11450 Blundell Rd, Richmond, BC',
                    'SFD',
                    '1',
                    'Owner',
                    '',
                    'Sunny Patel',
                    '604-555-0411',
                    '',
                    '',
                    '',
                    '',
                    '',
                    'Excavation',
                    '0',
                    '',
                    'Owner-Builder',
                    '',
                    '',
                    'Wait for Development',
                    '',
                    '3',
                    'Old home demolished; recheck in 3 months.',
                ],
            ],
        ];
    }

    /**
     * Parse an uploaded CSV, TXT, or XLSX file into normalized Entry payloads.
     *
     * @return list<array{row_number: int, raw_data: array<string, string>, normalized_data: array<string, mixed>}>
     */
    public function parse(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'xls') {
            throw new InvalidArgumentException('Legacy binary .xls files are not supported. Please save as .csv or .xlsx and re-upload.');
        }

        $matrix = match ($ext) {
            'xlsx'  => $this->readXlsxMatrix($file->getRealPath()),
            default => $this->readDelimitedMatrix($file->getRealPath()),
        };

        if (count($matrix) < 2) {
            throw new InvalidArgumentException('The uploaded file must include a header row and at least one data row.');
        }

        $rawHeaders = array_shift($matrix);
        $headers = array_map(fn ($h) => $this->normalizeHeader((string) $h), $rawHeaders);

        $rows = [];
        $rowNumber = 1;

        foreach ($matrix as $cells) {
            $rowNumber++;

            // Skip completely empty lines
            $nonEmpty = array_filter($cells, static fn ($v) => trim((string) $v) !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $idx => $headerKey) {
                if ($headerKey === '') {
                    continue;
                }
                $val = trim((string) ($cells[$idx] ?? ''));
                if ($val !== '' || ! array_key_exists($headerKey, $assoc)) {
                    $assoc[$headerKey] = $val;
                }
            }

            $rows[] = [
                'row_number'      => $rowNumber,
                'raw_data'        => $assoc,
                'normalized_data' => $this->normalizeRow($assoc),
            ];
        }

        if ($rows === []) {
            throw new InvalidArgumentException('No non-empty data rows were found in the uploaded file.');
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readDelimitedMatrix(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false || trim($content) === '') {
            return [];
        }

        // Strip UTF-8 BOM if present
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        // Detect delimiter from first line (comma vs tab vs semicolon)
        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = ',';
        if (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        } elseif (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_map(static fn ($v) => trim((string) $v), $line);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Lightweight native XLSX reader using ZipArchive + SimpleXML (zero Composer packages needed).
     *
     * @return list<list<string>>
     */
    private function readXlsxMatrix(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('XLSX reading requires PHP ZipArchive. Please upload as CSV instead.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('Unable to open the uploaded .xlsx file.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sst = new SimpleXMLElement($sharedXml);
            foreach ($sst->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $parts = [];
                    foreach ($si->r as $r) {
                        $parts[] = (string) $r->t;
                    }
                    $sharedStrings[] = implode('', $parts);
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new InvalidArgumentException('Could not locate worksheet data in the .xlsx file.');
        }

        $sheet = new SimpleXMLElement($sheetXml);
        $matrix = [];

        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            $maxCol = 0;

            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $colLetters = preg_replace('/\d+/', '', $ref) ?? 'A';
                $colIndex = $this->columnLettersToIndex($colLetters);
                $maxCol = max($maxCol, $colIndex);

                $type = (string) $cell['t'];
                $value = '';
                if ($type === 's') {
                    $idx = (int) $cell->v;
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) $cell->is->t;
                } else {
                    $value = (string) $cell->v;
                }

                $cells[$colIndex] = trim($value);
            }

            $ordered = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $ordered[] = $cells[$i] ?? '';
            }
            $matrix[] = $ordered;
        }

        return $matrix;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $letters = strtoupper($letters);
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function normalizeHeader(string $header): string
    {
        return Str::of($header)
            ->trim()
            ->lower()
            ->replace(['/', '-', '.', '_'], ' ')
            ->replaceMatches('/[^a-z0-9\s]+/', '')
            ->replaceMatches('/\s+/', '_')
            ->trim('_')
            ->value();
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $name = $this->firstFilled($row, ['client_name', 'project_name', 'client_project_name', 'name', 'project', 'client']);
        $address = $this->firstFilled($row, ['site_address', 'address', 'property_address', 'location']);
        $units = $this->firstFilled($row, ['number_of_units', 'units', 'unit_count']);
        $buildingType = $this->resolveBuildingType($this->firstFilled($row, ['building_type', 'property_type', 'type']));

        $contacts = $this->extractContacts($row);

        $stage = $this->resolveStage($this->firstFilled($row, ['current_stage', 'construction_stage', 'stage', 'home_stage', 'original_stage']));
        $completion = $this->resolveCompletion($this->firstFilled($row, ['stage_completion', 'current_stage_completion', 'completion', 'stage_percent']));

        $bucket = $this->resolveBucket($this->firstFilled($row, ['destination', 'bucket', 'section', 'transfer_to']));
        $dueDate = $this->resolveDate($this->firstFilled($row, ['due_date', 'follow_up_date', 'next_action_date']));
        $waitMonths = $this->firstFilled($row, ['wait_months', 'wait_for_months']);

        $notes = [];
        foreach (['notes', 'note', 'details', 'status', 'comments'] as $noteCol) {
            if (filled($row[$noteCol] ?? null)) {
                $notes[] = ['body' => '<p>'.e($row[$noteCol]).'</p>'];
            }
        }

        return [
            'name'                     => $name,
            'site_address'             => $address,
            'building_type'            => $buildingType,
            'number_of_units'          => $units !== null && is_numeric($units) ? max(1, (int) $units) : 1,
            'contacts'                 => $contacts,
            'current_stage'            => $stage,
            'current_stage_completion' => $completion,
            'work_activity_level'      => $this->matchOptionKey($this->firstFilled($row, ['work_activity', 'work_activity_level']), [
                'very_low', 'low', 'medium', 'high', 'very_high',
            ]),
            'materials_status'         => $this->matchOptionKey($this->firstFilled($row, ['materials_status', 'materials']), [
                'not_for_current_stage', 'for_current_stage', 'strong_for_current_stage', 'for_future_stage', 'strong_for_future_stage',
            ]),
            'builder_type'             => $this->matchOptionKey($this->firstFilled($row, ['builder_type']), [
                'owner_builder', 'small_builder', 'established_builder', 'volume_builder', 'luxury_custom_builder', 'flipper_renovator', 'retiring_legacy_builder',
            ]),
            'stories'                  => $this->matchOptionKey($this->firstFilled($row, ['stories']), [
                'bungalow', 'standard_2_story', 'three_story', 'four_plus_stories',
            ]),
            'square_footage'           => $this->resolveSqft($this->firstFilled($row, ['square_footage', 'sqft', 'size'])),
            'lot_type'                 => $this->matchOptionKey($this->firstFilled($row, ['lot_type']), [
                'flat_urban_lot', 'gentle_slope', 'moderate_slope', 'steep_slope', 'ravine_waterfront', 'narrow_lot', 'irregular_shape', 'limited_access', 'mature_trees_protected',
            ]),
            'neighborhood_type'        => $this->matchOptionKey($this->firstFilled($row, ['neighborhood_type', 'neighbourhood_type']), [
                'tract_development', 'suburban_subdivision', 'established_neighborhood', 'transitional', 'luxury_custom', 'heritage_district', 'waterfront_estate', 'rural', 'urban_infill',
            ]),
            'architectural_complexity' => $this->matchOptionKey($this->firstFilled($row, ['architectural_complexity', 'complexity']), [
                'simple_box', 'basic_l_shape', 'moderate', 'complex', 'modern', 'heritage_style', 'multi_level_split', 'curved_walls_roofs', 'integrated_garage', 'elevator_complex',
            ]),
            'bucket'                   => $bucket ?? 'entries',
            'due_date'                 => $dueDate,
            'wait_months'              => $waitMonths !== null && is_numeric($waitMonths) ? max(1, (int) $waitMonths) : 3,
            'notes'                    => $notes,
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<array<string, mixed>>
     */
    private function extractContacts(array $row): array
    {
        $contacts = [];

        // Contact 1 (standard template or simple phone/email columns)
        $c1Name = $this->firstFilled($row, ['contact_name', 'contact_1_name', 'builder_name', 'person_name']);
        $c1Phone = $this->firstFilled($row, ['contact_phone', 'contact_1_phone', 'phone', 'phone_number', 'builder_phone']);
        $c1Email = $this->firstFilled($row, ['contact_email', 'contact_1_email', 'email', 'e_mail', 'builder_email']);
        $c1RoleRaw = $this->firstFilled($row, ['contact_role', 'contact_1_role', 'role']);
        $c1Custom = $this->firstFilled($row, ['contact_custom_role', 'contact_1_custom_role', 'role_label']);

        if ($c1Name !== null || $c1Phone !== null || $c1Email !== null) {
            [$role, $roleLabel] = $this->resolveContactRole($c1RoleRaw, $c1Custom);
            $contacts[] = [
                'role'       => $role,
                'role_label' => $roleLabel ?? '',
                'name'       => $c1Name ?? '',
                'company'    => '',
                'phone'      => $c1Phone ?? '',
                'email'      => $c1Email ?? '',
                'is_primary' => true,
            ];
        }

        // Contact 2 (optional second person in template)
        $c2Name = $this->firstFilled($row, ['contact_2_name', 'secondary_contact_name']);
        $c2Phone = $this->firstFilled($row, ['contact_2_phone', 'secondary_contact_phone']);
        $c2Email = $this->firstFilled($row, ['contact_2_email', 'secondary_contact_email']);
        $c2RoleRaw = $this->firstFilled($row, ['contact_2_role', 'secondary_contact_role']);
        $c2Custom = $this->firstFilled($row, ['contact_2_custom_role']);

        if ($c2Name !== null || $c2Phone !== null || $c2Email !== null) {
            [$role, $roleLabel] = $this->resolveContactRole($c2RoleRaw, $c2Custom);
            $contacts[] = [
                'role'       => $role,
                'role_label' => $roleLabel ?? '',
                'name'       => $c2Name ?? '',
                'company'    => '',
                'phone'      => $c2Phone ?? '',
                'email'      => $c2Email ?? '',
                'is_primary' => $contacts === [],
            ];
        }

        // Legacy role-specific columns (developer_*, designer_*, owner_*, contractor_*)
        foreach (['developer', 'designer', 'owner', 'contractor'] as $roleKey) {
            $rName = $this->firstFilled($row, ["{$roleKey}_name"]);
            $rPhone = $this->firstFilled($row, ["{$roleKey}_phone", "{$roleKey}_phone_number"]);
            $rEmail = $this->firstFilled($row, ["{$roleKey}_email"]);

            if ($rName !== null || $rPhone !== null || $rEmail !== null) {
                $contacts[] = [
                    'role'       => $roleKey,
                    'role_label' => '',
                    'name'       => $rName ?? '',
                    'company'    => '',
                    'phone'      => $rPhone ?? '',
                    'email'      => $rEmail ?? '',
                    'is_primary' => $contacts === [],
                ];
            }
        }

        return $contacts;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function resolveContactRole(?string $rawRole, ?string $customLabel): array
    {
        if ($rawRole === null || trim($rawRole) === '') {
            return ['builder', null];
        }

        $norm = strtolower(trim($rawRole));
        $validRoles = array_keys(config('cct.contact_roles', []));

        if (in_array($norm, $validRoles, true)) {
            return [$norm, $norm === 'other' ? $customLabel : null];
        }

        // Unknown custom label directly in contact_role column => map cleanly to Other + custom label!
        return ['other', $customLabel ?: trim($rawRole)];
    }

    private function resolveBuildingType(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $norm = strtolower(trim($raw));

        return match (true) {
            str_contains($norm, 'sfd') || str_contains($norm, 'single') => 'sfd',
            str_contains($norm, 'multi') || str_contains($norm, 'duplex') || str_contains($norm, 'triplex') => 'multiplex',
            str_contains($norm, 'lane') => 'laneway',
            str_contains($norm, 'garden') => 'garden_suite',
            str_contains($norm, 'town') => 'townhomes',
            str_contains($norm, 'comm') => 'commercial',
            default => null,
        };
    }

    private function resolveStage(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        $stages = CpeStage::query()->where('active', true)->orderBy('sequence')->get();

        // Numeric code 1..14
        if (is_numeric($trimmed)) {
            $seq = (int) round((float) $trimmed);
            $bySeq = $stages->firstWhere('sequence', $seq);
            if ($bySeq) {
                return $bySeq->stage_key;
            }
        }

        $norm = strtolower(preg_replace('/[^a-z0-9]+/', '', $trimmed) ?? '');

        // Common field synonyms
        $synonyms = [
            'siding'     => 'cladding',
            'wrap'       => 'building_wrap',
            'excavating' => 'excavation',
            'roof'       => 'roofing',
            'mep'        => 'mep_rough_in',
            'roughin'    => 'mep_rough_in',
            'brick'      => 'stone_brick',
            'stone'      => 'stone_brick',
        ];

        foreach ($synonyms as $needle => $targetKey) {
            if (str_contains($norm, $needle)) {
                return $targetKey;
            }
        }

        foreach ($stages as $stage) {
            $keyNorm = strtolower(preg_replace('/[^a-z0-9]+/', '', $stage->stage_key) ?? '');
            $labelNorm = strtolower(preg_replace('/[^a-z0-9]+/', '', $stage->label) ?? '');
            if ($norm === $keyNorm || $norm === $labelNorm || str_contains($norm, $labelNorm)) {
                return $stage->stage_key;
            }
        }

        return null;
    }

    private function resolveCompletion(?string $raw): ?int
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $num = (float) str_replace('%', '', trim($raw));
        if ($num > 0 && $num <= 1) {
            $num *= 100;
        }

        $checkpoints = [0, 25, 50, 75, 100];
        $closest = 0;
        $bestDiff = PHP_INT_MAX;
        foreach ($checkpoints as $cp) {
            $diff = abs($num - $cp);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $closest = $cp;
            }
        }

        return $closest;
    }

    private function resolveBucket(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $norm = strtolower(trim($raw));
        $buckets = array_keys(config('cct.buckets', []));
        $underscored = str_replace([' ', '-'], '_', $norm);

        if (in_array($underscored, $buckets, true)) {
            return $underscored;
        }

        return match (true) {
            str_contains($norm, 'current') || str_contains($norm, 'sales') => 'current_clients',
            str_contains($norm, 'call') => 'calling_system',
            str_contains($norm, 'visit') => 'visit_in_person',
            str_contains($norm, 'wait') => 'wait_for_development',
            str_contains($norm, 'future') => 'future',
            str_contains($norm, 'trash') => 'trashed',
            str_contains($norm, 'complete') => 'completed',
            default => 'entries',
        };
    }

    private function resolveSqft(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $norm = strtolower(str_replace([',', ' ', 'sqft', 'sq', 'ft'], '', $raw));

        return match (true) {
            str_contains($norm, '<1500') || str_contains($norm, 'under1500') || str_contains($norm, 'cottage') => 'under_1500',
            str_contains($norm, '1500-2000') || str_contains($norm, '1500_2000') => '1500_2000',
            str_contains($norm, '2000-2500') || str_contains($norm, '2000_2500') => '2000_2500',
            str_contains($norm, '2500-3500') || str_contains($norm, '2500_3500') => '2500_3500',
            str_contains($norm, '3500-5000') || str_contains($norm, '3500_5000') => '3500_5000',
            str_contains($norm, '5000-7000') || str_contains($norm, '5000_7000') || str_contains($norm, 'mansion') => '5000_7000',
            str_contains($norm, '7000-9000') || str_contains($norm, '7000_9000') => '7000_9000',
            str_contains($norm, '9000-12000') || str_contains($norm, '9000_12000') => '9000_12000',
            str_contains($norm, '12000') => '12000_plus',
            default => null,
        };
    }

    private function resolveDate(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        // Excel serial date (e.g. 45980)
        if (is_numeric($raw) && (float) $raw > 30000 && (float) $raw < 70000) {
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $raw))->toDateString();
        }

        try {
            return Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<string>  $candidates
     */
    private function matchOptionKey(?string $raw, array $candidates): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $norm = strtolower(preg_replace('/[^a-z0-9]+/', '_', trim($raw)) ?? '');
        $norm = trim($norm, '_');

        foreach ($candidates as $key) {
            if ($norm === $key || str_contains($norm, $key) || str_contains($key, $norm)) {
                return $key;
            }
        }

        // Special friendly matches for stories
        if ($norm === '3_story' && in_array('three_story', $candidates, true)) {
            return 'three_story';
        }
        if (str_contains($norm, '4') && in_array('four_plus_stories', $candidates, true)) {
            return 'four_plus_stories';
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     * @param  list<string>  $keys
     */
    private function firstFilled(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim($row[$key]) !== '') {
                return trim($row[$key]);
            }
        }

        return null;
    }
}
