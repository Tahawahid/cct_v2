<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEntryRequest;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\CpeMultiplierCategory;
use App\Models\CpeStage;
use App\Models\EntryImportRow;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeCalculator;
use App\Services\Cpe\CpeProgressionService;
use App\Services\Cpe\CpeSyncService;
use App\Support\HtmlSanitizer;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class EntryController extends Controller
{
    public function __construct(
        private readonly ClientTransferService $transferService,
        private readonly CpeCalculator $cpeCalculator,
        private readonly CpeProgressionService $cpeProgression,
        private readonly CpeSyncService $cpeSync,
    ) {
    }

    public function index(Request $request): View
    {
        $this->ensureCpeCatalogSeeded();

        $search = trim((string) $request->query('q', ''));
        $bucket = trim((string) $request->query('bucket', ''));

        $clients = Client::query()
            ->with(['contacts', 'notes' => fn ($q) => $q->latest()->limit(1)])
            ->withCount(['contacts', 'notes', 'files'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('site_address', 'like', $like)
                        ->orWhereHas('contacts', function ($c) use ($like) {
                            $c->where('name', 'like', $like)
                                ->orWhere('role_label', 'like', $like)
                                ->orWhere('phone', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        });
                });
            })
            ->when($bucket !== '' && array_key_exists($bucket, config('cct.buckets', [])), function ($query) use ($bucket) {
                $query->where('bucket', $bucket);
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('entries.index', [
            'clients' => $clients,
            'buckets' => config('cct.buckets', []),
            'stages'  => CpeStage::query()->where('active', true)->orderBy('sequence')->pluck('label', 'stage_key'),
            'search'  => $search,
            'bucket'  => $bucket,
        ]);
    }

    public function create(Request $request): View
    {
        $importRow = null;
        $importRowId = $request->integer('import_row');
        if ($importRowId > 0) {
            $importRow = EntryImportRow::query()->with('import')->find($importRowId);
        }

        return view('entries.form', $this->formViewData(new Client(), $importRow));
    }

    public function store(StoreEntryRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $contacts = $request->sanitizedContacts();
        $notes = $request->sanitizedNotes();
        $destination = $validated['bucket'] ?? 'entries';
        $user = $request->user();

        $client = DB::transaction(function () use ($request, $validated, $contacts, $notes, $destination, $user): Client {
            $client = Client::query()->create([
                'name'                     => $this->nullIfBlank($validated['name'] ?? null),
                'site_address'             => $this->nullIfBlank($validated['site_address'] ?? null),
                'building_type'            => $validated['building_type'] ?? null,
                'number_of_units'          => $validated['number_of_units'] ?? 1,
                'bucket'                   => 'entries',
                'due_date'                 => $validated['due_date'] ?? null,
                'due_stage_trigger'        => $validated['due_stage_trigger'] ?? null,
                'current_stage'            => $validated['current_stage'] ?? null,
                'current_stage_completion' => $validated['current_stage_completion'] ?? (filled($validated['current_stage'] ?? null) ? 0 : null),
                'work_activity_level'      => $validated['work_activity_level'] ?? null,
                'materials_status'         => $validated['materials_status'] ?? null,
                'builder_type'             => $validated['builder_type'] ?? null,
                'visible_bottlenecks'      => array_values(array_filter($validated['visible_bottlenecks'] ?? [])),
                'stories'                  => $validated['stories'] ?? null,
                'square_footage'           => $validated['square_footage'] ?? null,
                'lot_type'                 => $validated['lot_type'] ?? null,
                'neighborhood_type'        => $validated['neighborhood_type'] ?? null,
                'architectural_complexity' => $validated['architectural_complexity'] ?? null,
                'last_observed_at'         => filled($validated['current_stage'] ?? null) ? now() : null,
                'assigned_user_id'         => $user?->id,
                'created_by_user_id'       => $user?->id,
            ]);

            foreach ($contacts as $index => $contact) {
                $client->contacts()->create($contact + ['sort_order' => $index]);
            }

            foreach ($notes as $noteBody) {
                $client->notes()->create([
                    'user_id' => $user?->id,
                    'context' => 'entry',
                    'body'    => $noteBody,
                ]);
            }

            $this->storeUploadedPhotos($request, $client);

            $observation = null;
            if (filled($client->current_stage)) {
                $observation = $client->observations()->create([
                    'user_id'                   => $user?->id,
                    'source'                    => 'entry',
                    'observed_at'               => now(),
                    'observed_stage'            => $client->current_stage,
                    'observed_stage_completion' => (int) ($client->current_stage_completion ?? 0),
                    'input_snapshot'            => $client->toCpeInput(),
                    'notes'                     => $notes !== [] ? strip_tags($notes[0]) : null,
                ]);

                $this->cpeProgression->captureAnchor($client);
            }

            if ($destination !== 'entries') {
                $this->transferService->transfer(
                    client: $client,
                    toBucket: $destination,
                    user: $user,
                    source: 'entry',
                    reason: 'Routed from Entry System.',
                    observation: $observation,
                    waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
                );
            }

            return $client->fresh();
        });

        $bucketLabel = config("cct.buckets.{$destination}", $destination);

        // If this entry came from a queued CSV import row, mark it processed & update batch counts
        $importRowId = isset($validated['import_row_id']) ? (int) $validated['import_row_id'] : 0;
        if ($importRowId > 0) {
            $importRow = EntryImportRow::query()->with('import')->find($importRowId);
            if ($importRow && $importRow->status !== 'processed') {
                $importRow->forceFill([
                    'status'       => 'processed',
                    'client_id'    => $client->id,
                    'processed_at' => now(),
                    'skipped_at'   => null,
                ])->save();
                $importRow->import?->recalculateCounts();
            }

            if ($request->input('after_save') === 'next_import') {
                $nextPending = EntryImportRow::query()
                    ->where('status', 'pending')
                    ->orderBy('entry_import_id')
                    ->orderBy('row_number')
                    ->first();

                if ($nextPending) {
                    $remaining = EntryImportRow::query()->where('status', 'pending')->count();

                    return redirect()
                        ->route('entries.create', ['import_row' => $nextPending->id])
                        ->with('status', "Saved \"{$client->display_name}\" to {$bucketLabel}. Loaded next queued row ({$remaining} pending).");
                }

                return redirect()
                    ->route('entries.imports.index')
                    ->with('status', "Saved \"{$client->display_name}\" to {$bucketLabel}. All queued CSV rows are now complete!");
            }
        }

        if ($request->input('after_save') === 'new') {
            return redirect()
                ->route('entries.create')
                ->with('status', "Saved \"{$client->display_name}\" to {$bucketLabel}. Ready for the next entry!");
        }

        return redirect()
            ->route('entries.show', $client)
            ->with('status', "Saved \"{$client->display_name}\" to {$bucketLabel}.");
    }

    public function show(Client $client): View
    {
        $this->ensureCpeCatalogSeeded();

        $client->load([
            'contacts',
            'notes.user',
            'files',
            'calls.contact',
            'observations',
            'transfers',
            'cpePredictionRuns' => fn ($q) => $q->latest()->limit(5),
        ]);

        $stages = CpeStage::query()->where('active', true)->orderBy('sequence')->get();
        $multiplierCategories = CpeMultiplierCategory::query()
            ->where('active', true)
            ->with(['options' => fn ($q) => $q->where('active', true)])
            ->orderBy('sort_order')
            ->get();

        // Map option keys to readable labels for display
        $factorLabels = [];
        foreach ($multiplierCategories as $category) {
            $optionsByKey = $category->options->pluck('label', 'option_key');
            $raw = $client->{$category->input_field};

            if (is_array($raw)) {
                $resolved = collect($raw)->map(fn ($k) => $optionsByKey[$k] ?? $k)->filter()->values()->all();
                if ($resolved !== []) {
                    $factorLabels[$category->label] = implode(', ', $resolved);
                }
            } elseif (filled($raw)) {
                $factorLabels[$category->label] = $optionsByKey[$raw] ?? (string) $raw;
            }
        }

        return view('entries.show', [
            'client'         => $client,
            'stages'         => $stages,
            'stageMap'       => $stages->keyBy('stage_key'),
            'checkpoints'    => config('cpe_checkpoints', []),
            'buckets'        => config('cct.buckets', []),
            'cpeSyncBuckets' => config('cct.cpe_sync_buckets', []),
            'buildingTypes'  => config('cct.building_types', []),
            'salesStages'    => config('cct.sales_stages', []),
            'factorLabels'   => $factorLabels,
            'latestRun'      => $client->cpePredictionRuns->first(),
        ]);
    }

    public function storeNote(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'body'    => ['required', 'string', 'max:15000'],
            'context' => ['nullable', 'string', 'max:40'],
        ]);

        $sanitized = HtmlSanitizer::sanitizeNote($validated['body']);
        if ($sanitized === null) {
            return redirect()
                ->route('entries.show', $client)
                ->withErrors(['body' => 'Please enter some note text before saving.']);
        }

        $client->notes()->create([
            'user_id' => $request->user()?->id,
            'context' => filled($validated['context'] ?? null) ? $validated['context'] : 'general',
            'body'    => $sanitized,
        ]);

        return redirect()
            ->route('entries.show', $client)
            ->with('status', 'Shared note added.');
    }

    public function destroyNote(Client $client, ClientNote $note): RedirectResponse
    {
        abort_unless((int) $note->client_id === (int) $client->id, 404);
        $note->delete();

        return redirect()
            ->route('entries.show', $client)
            ->with('status', 'Note deleted.');
    }

    public function transfer(Request $request, Client $client): RedirectResponse
    {
        $bucketKeys = array_keys(config('cct.buckets', []));
        $validated = $request->validate([
            'to_bucket'   => ['required', 'string', Rule::in($bucketKeys)],
            'wait_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'reason'      => ['nullable', 'string', 'max:255'],
        ]);

        $toBucket = $validated['to_bucket'];
        $this->transferService->transfer(
            client: $client,
            toBucket: $toBucket,
            user: $request->user(),
            source: 'profile_transfer',
            reason: $validated['reason'] ?? null,
            waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
        );

        $label = config("cct.buckets.{$toBucket}", $toBucket);

        if ($toBucket === 'trashed') {
            return redirect()
                ->route('entries.index')
                ->with('status', "Moved \"{$client->display_name}\" to Trashed.");
        }

        return redirect()
            ->route('entries.show', $client)
            ->with('status', "Moved \"{$client->display_name}\" to {$label}.");
    }

    public function correctStage(Request $request, Client $client): RedirectResponse
    {
        $this->ensureCpeCatalogSeeded();

        $validated = $request->validate([
            'actual_stage'      => ['required', 'string', Rule::exists('cpe_stages', 'stage_key')],
            'actual_completion' => ['nullable', 'integer', Rule::in(config('cct.stage_completion_values', [0, 25, 50, 75, 100]))],
            'notes'             => ['nullable', 'string', 'max:1000'],
        ]);

        $observation = $this->cpeProgression->recordFieldCorrection(
            client: $client,
            actualStageKey: $validated['actual_stage'],
            actualCompletion: (int) ($validated['actual_completion'] ?? 0),
            user: $request->user(),
            notes: $this->nullIfBlank($validated['notes'] ?? null),
        );

        $this->cpeSync->syncClient($client->fresh(), user: $request->user(), source: 'stage_correction', observation: $observation);

        return redirect()
            ->route('entries.show', $client)
            ->with('status', 'Construction stage updated & logged for prediction calibration.');
    }

    public function edit(Client $client): View
    {
        $client->load(['contacts', 'notes', 'files']);

        return view('entries.form', $this->formViewData($client));
    }

    public function update(StoreEntryRequest $request, Client $client): RedirectResponse
    {
        $validated = $request->validated();
        $contacts = $request->sanitizedContacts();
        $notes = $request->sanitizedNotes();
        $destination = $validated['bucket'] ?? $client->bucket;
        $user = $request->user();

        DB::transaction(function () use ($request, $client, $validated, $contacts, $notes, $destination, $user): void {
            $stageChanged = ($validated['current_stage'] ?? null) !== $client->current_stage
                || (($validated['current_stage_completion'] ?? null) !== null
                    && (int) $validated['current_stage_completion'] !== (int) $client->current_stage_completion);

            $client->forceFill([
                'name'                     => $this->nullIfBlank($validated['name'] ?? null),
                'site_address'             => $this->nullIfBlank($validated['site_address'] ?? null),
                'building_type'            => $validated['building_type'] ?? null,
                'number_of_units'          => $validated['number_of_units'] ?? 1,
                'due_date'                 => $validated['due_date'] ?? null,
                'due_stage_trigger'        => $validated['due_stage_trigger'] ?? null,
                'current_stage'            => $validated['current_stage'] ?? null,
                'current_stage_completion' => $validated['current_stage_completion'] ?? (filled($validated['current_stage'] ?? null) ? 0 : null),
                'work_activity_level'      => $validated['work_activity_level'] ?? null,
                'materials_status'         => $validated['materials_status'] ?? null,
                'builder_type'             => $validated['builder_type'] ?? null,
                'visible_bottlenecks'      => array_values(array_filter($validated['visible_bottlenecks'] ?? [])),
                'stories'                  => $validated['stories'] ?? null,
                'square_footage'           => $validated['square_footage'] ?? null,
                'lot_type'                 => $validated['lot_type'] ?? null,
                'neighborhood_type'        => $validated['neighborhood_type'] ?? null,
                'architectural_complexity' => $validated['architectural_complexity'] ?? null,
            ])->save();

            $client->contacts()->delete();
            foreach ($contacts as $index => $contact) {
                $client->contacts()->create($contact + ['sort_order' => $index]);
            }

            foreach ($notes as $noteBody) {
                $client->notes()->create([
                    'user_id' => $user?->id,
                    'context' => 'entry',
                    'body'    => $noteBody,
                ]);
            }

            $this->storeUploadedPhotos($request, $client);

            $observation = null;
            if ($stageChanged && filled($client->current_stage)) {
                $observation = $client->observations()->create([
                    'user_id'                   => $user?->id,
                    'source'                    => 'entry_edit',
                    'observed_at'               => now(),
                    'observed_stage'            => $client->current_stage,
                    'observed_stage_completion' => (int) ($client->current_stage_completion ?? 0),
                    'input_snapshot'            => $client->toCpeInput(),
                    'notes'                     => $notes !== [] ? strip_tags($notes[0]) : null,
                ]);

                $this->cpeProgression->captureAnchor($client);
            }

            if ($destination !== $client->bucket) {
                $this->transferService->transfer(
                    client: $client,
                    toBucket: $destination,
                    user: $user,
                    source: 'entry_edit',
                    reason: 'Updated destination from Entry edit.',
                    observation: $observation,
                    waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
                );
            } else {
                $this->cpeSync->syncClient($client, user: $user, source: 'entry_edit', observation: $observation);
            }
        });

        return redirect()
            ->route('entries.show', $client)
            ->with('status', "Updated \"{$client->fresh()->display_name}\".");
    }

    public function cpePreview(Request $request): JsonResponse
    {
        $this->ensureCpeCatalogSeeded();

        if (! filled($request->input('current_stage'))) {
            return response()->json(['ready' => false]);
        }

        try {
            $result = $this->cpeCalculator->calculate([
                'current_stage'            => $request->input('current_stage'),
                'current_stage_completion' => $request->input('current_stage_completion', 0),
                'work_activity_level'      => $request->input('work_activity_level'),
                'materials_status'         => $request->input('materials_status'),
                'builder_type'             => $request->input('builder_type'),
                'visible_bottlenecks'      => $request->input('visible_bottlenecks', []),
                'stories'                  => $request->input('stories'),
                'square_footage'           => $request->input('square_footage'),
                'number_of_units'          => $request->input('number_of_units', 1),
                'lot_type'                 => $request->input('lot_type'),
                'neighborhood_type'        => $request->input('neighborhood_type'),
                'architectural_complexity' => $request->input('architectural_complexity'),
            ]);

            return response()->json([
                'ready'                   => true,
                'stage_label'             => $result['stage']['label'],
                'stage_completion'        => $result['stage_completion'],
                'current_overall_percent' => round($result['current_overall_percent'] * 100, 1),
                'total_multiplier'        => $result['total_multiplier'],
                'projected_days'          => $result['projected_days'],
                'total_scaled_days'       => $result['total_scaled_days'],
                'projected_flooring_date' => $result['projected_flooring_date'],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ready' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function checkAddress(Request $request): JsonResponse
    {
        $address = trim((string) $request->query('address', ''));
        $ignoreId = $request->integer('ignore_id');

        $fingerprint = Client::addressFingerprint($address);
        if ($fingerprint === null) {
            return response()->json(['match' => null]);
        }

        $existing = Client::withTrashed()
            ->where('site_address_fingerprint', $fingerprint)
            ->when($ignoreId > 0, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();

        if (! $existing) {
            return response()->json(['match' => null]);
        }

        return response()->json([
            'match' => [
                'id'           => $existing->id,
                'display_name' => $existing->display_name,
                'bucket'       => $existing->bucket,
                'bucket_label' => config("cct.buckets.{$existing->bucket}", $existing->bucket),
                'trashed'      => $existing->trashed(),
                'edit_url'     => $existing->trashed() ? null : route('entries.edit', $existing),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formViewData(Client $client, ?EntryImportRow $importRow = null): array
    {
        $this->ensureCpeCatalogSeeded();

        $prefill = $importRow ? ($importRow->normalized_data ?? []) : [];

        // Hydrate unsaved client attributes from CSV row prefill so Blade/Alpine read one unified source
        if (! $client->exists && $prefill !== []) {
            $client->forceFill([
                'name'                     => $prefill['name'] ?? null,
                'site_address'             => $prefill['site_address'] ?? null,
                'building_type'            => $prefill['building_type'] ?? null,
                'number_of_units'          => $prefill['number_of_units'] ?? 1,
                'current_stage'            => $prefill['current_stage'] ?? null,
                'current_stage_completion' => $prefill['current_stage_completion'] ?? null,
                'work_activity_level'      => $prefill['work_activity_level'] ?? null,
                'materials_status'         => $prefill['materials_status'] ?? null,
                'builder_type'             => $prefill['builder_type'] ?? null,
                'stories'                  => $prefill['stories'] ?? null,
                'square_footage'           => $prefill['square_footage'] ?? null,
                'lot_type'                 => $prefill['lot_type'] ?? null,
                'neighborhood_type'        => $prefill['neighborhood_type'] ?? null,
                'architectural_complexity' => $prefill['architectural_complexity'] ?? null,
                'bucket'                   => $prefill['bucket'] ?? 'entries',
                'due_date'                 => $prefill['due_date'] ?? null,
            ]);
        }

        $stages = CpeStage::query()
            ->where('active', true)
            ->orderBy('sequence')
            ->get();

        $multiplierCategories = CpeMultiplierCategory::query()
            ->where('active', true)
            ->with(['options' => fn ($q) => $q->where('active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        if ($client->exists && $client->contacts->isNotEmpty()) {
            $initialContacts = $client->contacts->map(fn ($c) => [
                'role'       => $c->role ?: 'builder',
                'role_label' => (string) ($c->role_label ?? ''),
                'name'       => (string) ($c->name ?? ''),
                'company'    => (string) ($c->company ?? ''),
                'phone'      => (string) ($c->phone ?? ''),
                'email'      => (string) ($c->email ?? ''),
                'is_primary' => (bool) $c->is_primary,
            ])->values()->all();
        } elseif (! empty($prefill['contacts'])) {
            $initialContacts = $prefill['contacts'];
        } else {
            $initialContacts = [[
                'role'       => 'builder',
                'role_label' => '',
                'name'       => '',
                'company'    => '',
                'phone'      => '',
                'email'      => '',
                'is_primary' => true,
            ]];
        }

        $oldNotes = old('notes');
        if (is_array($oldNotes) && $oldNotes !== []) {
            $initialNotes = array_values(array_map(fn ($n) => ['body' => (string) $n], $oldNotes));
        } elseif (! empty($prefill['notes'])) {
            $initialNotes = $prefill['notes'];
        } else {
            $initialNotes = [['body' => '']];
        }

        $totalPendingImports = EntryImportRow::query()->where('status', 'pending')->count();

        return [
            'client'               => $client,
            'isEdit'               => $client->exists,
            'importRow'            => $importRow,
            'prefillWaitMonths'    => $prefill['wait_months'] ?? 3,
            'totalPendingImports'  => $totalPendingImports,
            'stages'               => $stages,
            'checkpoints'          => config('cpe_checkpoints', []),
            'multiplierCategories' => $multiplierCategories,
            'contactRoles'         => config('cct.contact_roles', []),
            'buildingTypes'        => config('cct.building_types', []),
            'buckets'              => config('cct.buckets', []),
            'cpeSyncBuckets'       => config('cct.cpe_sync_buckets', []),
            'initialContacts'      => old('contacts', $initialContacts),
            'initialNotes'         => $initialNotes,
        ];
    }

    private function ensureCpeCatalogSeeded(): void
    {
        if (CpeStage::query()->exists() && CpeMultiplierCategory::query()->exists()) {
            return;
        }

        app(CpeSeeder::class)->run();
    }

    private function storeUploadedPhotos(StoreEntryRequest $request, Client $client): void
    {
        if (! $request->hasFile('photos')) {
            return;
        }

        foreach ($request->file('photos', []) as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $path = $file->store("client-files/{$client->id}", 'public');

            $client->files()->create([
                'uploaded_by_user_id' => $request->user()?->id,
                'category'            => 'site',
                'path'                => $path,
                'original_name'       => $file->getClientOriginalName(),
                'mime_type'           => $file->getClientMimeType(),
                'size_bytes'          => $file->getSize(),
            ]);
        }
    }

    private function nullIfBlank(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
