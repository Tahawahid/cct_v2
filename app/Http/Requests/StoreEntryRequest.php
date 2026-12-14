<?php

namespace App\Http\Requests;

use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every single field is strictly optional. Validation only checks format
     * when a value is actually provided.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $bucketKeys = array_keys(config('cct.buckets', []));
        $contactRoles = array_keys(config('cct.contact_roles', []));
        $buildingTypes = array_keys(config('cct.building_types', []));

        return [
            // Step 1: Client / Project & Site
            'name'            => ['nullable', 'string', 'max:255'],
            'site_address'    => ['nullable', 'string', 'max:255'],
            'building_type'   => ['nullable', 'string', Rule::in($buildingTypes)],
            'number_of_units' => ['nullable', 'integer', 'min:1', 'max:500'],

            // Step 2: Dynamic People / Contacts
            'contacts'              => ['nullable', 'array', 'max:25'],
            'contacts.*.id'         => ['nullable', 'integer'],
            'contacts.*.role'       => ['nullable', 'string', Rule::in($contactRoles)],
            'contacts.*.role_label' => ['nullable', 'string', 'max:80'],
            'contacts.*.name'       => ['nullable', 'string', 'max:255'],
            'contacts.*.company'    => ['nullable', 'string', 'max:255'],
            'contacts.*.phone'      => ['nullable', 'string', 'max:40'],
            'contacts.*.email'      => ['nullable', 'email', 'max:255'],
            'contacts.*.is_primary' => ['nullable', 'boolean'],

            // Step 3: Construction & CPE Snapshot
            'current_stage'            => ['nullable', 'string', 'max:40', Rule::exists('cpe_stages', 'stage_key')],
            'current_stage_completion' => ['nullable', 'integer', Rule::in(config('cct.stage_completion_values', [0, 25, 50, 75, 100]))],
            'work_activity_level'      => ['nullable', 'string', 'max:60'],
            'materials_status'         => ['nullable', 'string', 'max:60'],
            'builder_type'             => ['nullable', 'string', 'max:60'],
            'visible_bottlenecks'      => ['nullable', 'array'],
            'visible_bottlenecks.*'    => ['nullable', 'string', 'max:60'],
            'stories'                  => ['nullable', 'string', 'max:60'],
            'square_footage'           => ['nullable', 'string', 'max:60'],
            'lot_type'                 => ['nullable', 'string', 'max:60'],
            'neighborhood_type'        => ['nullable', 'string', 'max:60'],
            'architectural_complexity' => ['nullable', 'string', 'max:60'],

            // Step 4: Multiple Rich-Text Notes, Photos & Routing
            'import_row_id'     => ['nullable', 'integer', Rule::exists('entry_import_rows', 'id')],
            'note'              => ['nullable', 'string', 'max:15000'],
            'notes'             => ['nullable', 'array', 'max:25'],
            'notes.*'           => ['nullable', 'string', 'max:15000'],
            'photos'            => ['nullable', 'array', 'max:15'],
            'photos.*'          => ['file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:10240'],
            'bucket'            => ['nullable', 'string', Rule::in($bucketKeys)],
            'wait_months'       => ['nullable', 'integer', 'min:1', 'max:60'],
            'due_date'          => ['nullable', 'date'],
            'due_stage_trigger' => ['nullable', 'string', 'max:40', Rule::exists('cpe_stages', 'stage_key')],
        ];
    }

    /**
     * Filter out completely blank contact rows so empty default inputs never fail or save noise.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sanitizedContacts(): array
    {
        $rows = $this->input('contacts', []);
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $role = filled($row['role'] ?? null) ? (string) $row['role'] : 'builder';
            $roleLabel = trim((string) ($row['role_label'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $company = trim((string) ($row['company'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));

            // Skip completely blank contact rows
            if ($name === '' && $company === '' && $phone === '' && $email === '' && ($role !== 'other' || $roleLabel === '')) {
                continue;
            }

            $clean[] = [
                'role'       => $role,
                'role_label' => ($role === 'other' && $roleLabel !== '') ? $roleLabel : null,
                'name'       => $name !== '' ? $name : null,
                'company'    => $company !== '' ? $company : null,
                'phone'      => $phone !== '' ? $phone : null,
                'email'      => $email !== '' ? $email : null,
                'is_primary' => filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        if ($clean !== [] && ! collect($clean)->contains('is_primary', true)) {
            $clean[0]['is_primary'] = true;
        }

        return $clean;
    }

    /**
     * Sanitize and collect all non-empty rich-text notes (supports both `notes[]` and legacy `note`).
     *
     * @return list<string>
     */
    public function sanitizedNotes(): array
    {
        $rawNotes = [];

        if (is_array($this->input('notes'))) {
            $rawNotes = $this->input('notes');
        }

        if (filled($this->input('note'))) {
            $rawNotes[] = (string) $this->input('note');
        }

        $clean = [];
        foreach ($rawNotes as $raw) {
            if (! is_string($raw)) {
                continue;
            }
            $sanitized = HtmlSanitizer::sanitizeNote($raw);
            if ($sanitized !== null) {
                $clean[] = $sanitized;
            }
        }

        return $clean;
    }
}
