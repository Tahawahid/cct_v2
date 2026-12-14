<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ClientNote;
use App\Models\CpeStage;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeProgressionService;
use App\Services\Cpe\CpeSyncService;
use App\Support\HtmlSanitizer;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesManagerController extends Controller
{
    /** @var array<string, int> */
    private const SALES_STAGE_ORDER = [
        'met_owner'    => 1,
        'estimation'   => 2,
        'invoice'      => 3,
        'installation' => 4,
        'follow_up'    => 5,
    ];

    public function __construct(
        private readonly ClientTransferService $transferService,
        private readonly CpeProgressionService $cpeProgression,
        private readonly CpeSyncService $cpeSync,
    ) {
    }

    public function index(Request $request): View
    {
        $this->ensureStagesSeeded();

        $search = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', 'due_date');
        $filter = (string) $request->query('filter', '');
        $selectedId = $request->integer('client');

        if (! in_array($sort, ['due_date', 'sales_pipeline', 'project_value', 'date_added'], true)) {
            $sort = 'due_date';
        }

        $today = Carbon::today()->toDateString();
        $weekEnd = Carbon::today()->addDays(7)->toDateString();

        // Lightweight aggregate stats for all Current Clients
        $baseQuery = Client::query()->where('bucket', 'current_clients');
        $stats = [
            'overdue' => (clone $baseQuery)->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count(),
            'today'   => (clone $baseQuery)->whereDate('due_date', '=', $today)->count(),
            'week'    => (clone $baseQuery)->whereNotNull('due_date')->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $weekEnd)->count(),
            'total'   => (clone $baseQuery)->count(),
            'value'   => (float) (clone $baseQuery)->sum('project_value'),
        ];

        // Build filtered lightweight queue (only minimal columns for instant speed)
        $queueQuery = Client::query()
            ->where('bucket', 'current_clients')
            ->select([
                'id', 'name', 'site_address', 'due_date', 'due_stage_trigger',
                'sales_stage', 'met_with_owner', 'project_value',
                'current_stage', 'current_stage_completion', 'created_at',
            ]);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $queueQuery->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('site_address', 'like', $like)
                    ->orWhereHas('contacts', function ($c) use ($like) {
                        $c->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        if ($filter === 'overdue') {
            $queueQuery->whereNotNull('due_date')->whereDate('due_date', '<', $today);
        } elseif ($filter === 'today') {
            $queueQuery->whereDate('due_date', '=', $today);
        } elseif ($filter === 'week') {
            $queueQuery->whereNotNull('due_date')->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $weekEnd);
        }

        $queue = $this->sortQueue($queueQuery->get(), $sort)->values();

        // Pick active client from queue (explicit ID or first in queue)
        $activeIndex = 0;
        if ($selectedId > 0) {
            $foundIdx = $queue->search(fn (Client $c) => (int) $c->id === $selectedId);
            if ($foundIdx !== false) {
                $activeIndex = (int) $foundIdx;
            }
        }

        $activeStub = $queue->get($activeIndex);
        $activeClient = null;
        $prevClientId = null;
        $nextClientId = null;
        $attachableClients = collect();

        if ($activeStub) {
            $activeClient = Client::query()
                ->with([
                    'contacts',
                    'notes.user',
                    'files',
                    'attachedClients.contacts',
                    'cpePredictionRuns' => fn ($q) => $q->latest()->limit(1),
                ])
                ->find($activeStub->id);

            $prevClientId = $activeIndex > 0 ? $queue->get($activeIndex - 1)?->id : null;
            $nextClientId = $activeIndex < ($queue->count() - 1) ? $queue->get($activeIndex + 1)?->id : null;

            $alreadyAttachedIds = $activeClient
                ? $activeClient->attachedClients->pluck('id')->push($activeClient->id)->all()
                : [];

            $attachableClients = Client::query()
                ->whereIn('bucket', ['current_clients', 'visit_in_person', 'calling_system', 'entries'])
                ->whereNotIn('id', $alreadyAttachedIds)
                ->select(['id', 'name', 'site_address', 'bucket', 'project_value'])
                ->orderBy('name')
                ->limit(100)
                ->get();
        }

        $stages = CpeStage::query()->where('active', true)->orderBy('sequence')->get();

        return view('sales-manager.index', [
            'stats'             => $stats,
            'queue'             => $queue,
            'activeClient'      => $activeClient,
            'activeIndex'       => $activeIndex,
            'prevClientId'      => $prevClientId,
            'nextClientId'      => $nextClientId,
            'attachableClients' => $attachableClients,
            'stages'            => $stages,
            'stageMap'          => $stages->keyBy('stage_key'),
            'checkpoints'       => config('cpe_checkpoints', []),
            'salesStages'       => config('cct.sales_stages', []),
            'buckets'           => config('cct.buckets', []),
            'search'            => $search,
            'sort'              => $sort,
            'filter'            => $filter,
        ]);
    }

    public function updatePipeline(Request $request, Client $client): JsonResponse|RedirectResponse
    {
        $salesStageKeys = array_keys(config('cct.sales_stages', []));

        $validated = $request->validate([
            'sales_stage'            => ['nullable', 'string', Rule::in($salesStageKeys)],
            'met_with_owner'         => ['nullable', 'boolean'],
            'project_value'          => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'stage_notes'            => ['nullable', 'array'],
            'stage_notes.met_owner'  => ['nullable', 'string', 'max:5000'],
            'stage_notes.samples'    => ['nullable', 'string', 'max:5000'],
            'stage_notes.measurement'=> ['nullable', 'string', 'max:5000'],
            'stage_notes.estimate'   => ['nullable', 'string', 'max:5000'],
            'stage_notes.invoice'    => ['nullable', 'string', 'max:5000'],
            'stage_notes.installation'=> ['nullable', 'string', 'max:5000'],
            'stage_notes.follow_up'  => ['nullable', 'string', 'max:5000'],
        ]);

        $updates = [];

        if (array_key_exists('sales_stage', $validated) && filled($validated['sales_stage'])) {
            $updates['sales_stage'] = $validated['sales_stage'];
        }

        if ($request->has('met_with_owner')) {
            $updates['met_with_owner'] = $request->input('met_with_owner') === null || $request->input('met_with_owner') === ''
                ? null
                : $request->boolean('met_with_owner');
        }

        if ($request->has('project_value')) {
            $rawVal = $request->input('project_value');
            $updates['project_value'] = ($rawVal === null || $rawVal === '') ? null : round((float) $rawVal, 2);
        }

        if (isset($validated['stage_notes']) && is_array($validated['stage_notes'])) {
            $existingNotes = is_array($client->sales_stage_notes) ? $client->sales_stage_notes : [];
            foreach ($validated['stage_notes'] as $key => $val) {
                $existingNotes[$key] = $val !== null ? trim($val) : '';
            }
            $updates['sales_stage_notes'] = $existingNotes;
        }

        if ($updates !== []) {
            $client->forceFill($updates)->save();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok'            => true,
                'sales_stage'   => $client->sales_stage,
                'met_with_owner'=> $client->met_with_owner,
                'project_value' => $client->project_value !== null ? (float) $client->project_value : null,
                'stage_notes'   => $client->sales_stage_notes ?? [],
            ]);
        }

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Sales pipeline updated.');
    }

    public function updateDueDate(Request $request, Client $client): RedirectResponse
    {
        $this->ensureStagesSeeded();

        $validated = $request->validate([
            'mode'              => ['required', 'string', Rule::in(['date', 'stage', 'clear'])],
            'due_date'          => ['nullable', 'date'],
            'due_stage_trigger' => ['nullable', 'string', Rule::exists('cpe_stages', 'stage_key')],
        ]);

        if ($validated['mode'] === 'date' && filled($validated['due_date'] ?? null)) {
            $client->forceFill([
                'due_date'          => $validated['due_date'],
                'due_stage_trigger' => null,
            ])->save();
            $message = 'Due date updated to '.Carbon::parse($validated['due_date'])->format('M j, Y').'.';
        } elseif ($validated['mode'] === 'stage' && filled($validated['due_stage_trigger'] ?? null)) {
            $stageLabel = CpeStage::query()->where('stage_key', $validated['due_stage_trigger'])->value('label')
                ?? $validated['due_stage_trigger'];
            $client->forceFill([
                'due_date'          => null,
                'due_stage_trigger' => $validated['due_stage_trigger'],
            ])->save();
            $message = "Client will automatically reappear when construction reaches {$stageLabel}.";
        } else {
            $client->forceFill([
                'due_date'          => null,
                'due_stage_trigger' => null,
            ])->save();
            $message = 'Due date cleared.';
        }

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', $message);
    }

    public function attachClient(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'attached_client_ids'   => ['required', 'array', 'min:1'],
            'attached_client_ids.*' => ['integer', Rule::exists('clients', 'id')],
        ]);

        $ids = collect($validated['attached_client_ids'])
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === (int) $client->id)
            ->unique()
            ->values();

        if ($ids->isNotEmpty()) {
            $client->attachedClients()->syncWithoutDetaching($ids->all());
        }

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', $ids->count().' client(s) attached for grouped visits.');
    }

    public function detachClient(Request $request, Client $client, Client $attached): RedirectResponse
    {
        $client->attachedClients()->detach($attached->id);

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', "Removed \"{$attached->display_name}\" from attached clients.");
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
        $name = $client->display_name;

        $this->transferService->transfer(
            client: $client,
            toBucket: $toBucket,
            user: $request->user(),
            source: 'sales_manager',
            reason: $validated['reason'] ?? null,
            waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
        );

        $label = config("cct.buckets.{$toBucket}", $toBucket);

        // Move straight to the next Current Client in the queue
        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, null))
            ->with('status', "Transferred \"{$name}\" to {$label}.");
    }

    public function storeNote(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:15000'],
        ]);

        $sanitized = HtmlSanitizer::sanitizeNote($validated['body']);
        if ($sanitized === null) {
            return redirect()
                ->route('sales-manager.index', $this->preservedParams($request, $client->id))
                ->withErrors(['body' => 'Please enter note content before saving.']);
        }

        $client->notes()->create([
            'user_id' => $request->user()?->id,
            'context' => 'sales',
            'body'    => $sanitized,
        ]);

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Shared note added.');
    }

    public function destroyNote(Request $request, Client $client, ClientNote $note): RedirectResponse
    {
        abort_unless((int) $note->client_id === (int) $client->id, 404);
        $note->delete();

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Note deleted.');
    }

    public function storeFile(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(['site', 'sample', 'measurement', 'estimate', 'invoice', 'other'])],
            'files'    => ['required', 'array', 'min:1', 'max:10'],
            'files.*'  => ['file', 'mimes:jpg,jpeg,png,webp,gif,pdf,csv,xlsx,docx', 'max:10240'],
            'notes'    => ['nullable', 'string', 'max:500'],
        ]);

        foreach ($request->file('files', []) as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $path = $file->store("client-files/{$client->id}", 'public');
            $client->files()->create([
                'uploaded_by_user_id' => $request->user()?->id,
                'category'            => $validated['category'],
                'path'                => $path,
                'original_name'       => $file->getClientOriginalName(),
                'mime_type'           => $file->getClientMimeType(),
                'size_bytes'          => $file->getSize(),
                'notes'               => $validated['notes'] ?? null,
            ]);
        }

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'File(s) uploaded.');
    }

    public function destroyFile(Request $request, Client $client, ClientFile $file): RedirectResponse
    {
        abort_unless((int) $file->client_id === (int) $client->id, 404);
        Storage::disk('public')->delete($file->path);
        $file->delete();

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'File deleted.');
    }

    public function correctStage(Request $request, Client $client): RedirectResponse
    {
        $this->ensureStagesSeeded();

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
            notes: filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        );

        $this->cpeSync->syncClient($client->fresh(), user: $request->user(), source: 'stage_correction', observation: $observation);

        return redirect()
            ->route('sales-manager.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Construction stage corrected & CPE re-synced.');
    }

    public function exportCsv(): StreamedResponse
    {
        $clients = Client::query()
            ->where('bucket', 'current_clients')
            ->with(['contacts'])
            ->withCount('notes')
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC')
            ->get();

        $stageLabels = CpeStage::query()->pluck('label', 'stage_key');
        $salesStages = config('cct.sales_stages', []);
        $filename = 'current-clients-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($clients, $stageLabels, $salesStages) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Client / Project Name',
                'Address',
                'Primary Contact',
                'Role',
                'Phone',
                'Email',
                'Sales Stage',
                'Met Owner',
                'Project Value',
                'Due Date',
                'Stage Trigger',
                'Construction Stage',
                'Stage %',
                'Projected Flooring Date',
                'Shared Notes Count',
            ]);

            foreach ($clients as $client) {
                $primary = $client->contacts->first();
                fputcsv($out, array_map([$this, 'safeCsvCell'], [
                    $client->display_name,
                    $client->site_address ?? '',
                    $primary?->name ?? '',
                    $primary?->display_role ?? '',
                    $primary?->phone ?? '',
                    $primary?->email ?? '',
                    $salesStages[$client->sales_stage] ?? ($client->sales_stage ?? ''),
                    $client->met_with_owner === null ? '' : ($client->met_with_owner ? 'Yes' : 'No'),
                    $client->project_value !== null ? number_format((float) $client->project_value, 2, '.', '') : '',
                    $client->due_date?->toDateString() ?? '',
                    $client->due_stage_trigger ? ($stageLabels[$client->due_stage_trigger] ?? $client->due_stage_trigger) : '',
                    $client->current_stage ? ($stageLabels[$client->current_stage] ?? $client->current_stage) : '',
                    $client->current_stage_completion !== null ? $client->current_stage_completion.'%' : '',
                    $client->projected_flooring_date?->toDateString() ?? '',
                    (string) $client->notes_count,
                ]));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @return \Illuminate\Support\Collection<int, Client>
     */
    private function sortQueue($clients, string $sort)
    {
        return match ($sort) {
            'sales_pipeline' => $clients->sortByDesc(fn (Client $c) => [
                self::SALES_STAGE_ORDER[$c->sales_stage ?? 'met_owner'] ?? 0,
                (float) ($c->project_value ?? 0),
                -$c->id,
            ]),
            'project_value' => $clients->sortByDesc(fn (Client $c) => [
                $c->project_value !== null ? 1 : 0,
                (float) ($c->project_value ?? 0),
                -$c->id,
            ]),
            'date_added' => $clients->sortByDesc(fn (Client $c) => [
                $c->created_at?->timestamp ?? 0,
                $c->id,
            ]),
            default => $clients->sortBy(fn (Client $c) => [
                $c->due_date ? 0 : 1,
                $c->due_date?->toDateString() ?? '9999-12-31',
                -(float) ($c->project_value ?? 0),
                $c->id,
            ]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function preservedParams(Request $request, ?int $clientId): array
    {
        return array_filter([
            'client' => $clientId,
            'sort'   => $request->input('sort', $request->query('sort')),
            'q'      => $request->input('q', $request->query('q')),
            'filter' => $request->input('filter', $request->query('filter')),
        ], static fn ($v) => $v !== null && $v !== '');
    }

    private function safeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    private function ensureStagesSeeded(): void
    {
        if (! CpeStage::query()->exists()) {
            app(CpeSeeder::class)->run();
        }
    }
}
