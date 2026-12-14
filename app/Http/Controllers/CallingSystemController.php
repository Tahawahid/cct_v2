<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientNote;
use App\Models\CpeStage;
use App\Services\CallingQueueService;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeProgressionService;
use App\Services\Cpe\CpeSyncService;
use App\Support\HtmlSanitizer;
use App\Support\PhoneNumber;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallingSystemController extends Controller
{
    public function __construct(
        private readonly CallingQueueService $queueService,
        private readonly ClientTransferService $transferService,
        private readonly CpeProgressionService $cpeProgression,
        private readonly CpeSyncService $cpeSync,
    ) {
    }

    public function index(Request $request): View
    {
        $this->ensureStagesSeeded();

        $lane = (string) $request->query('lane', 'ready');
        if (! in_array($lane, ['ready', 'cooldown', 'scheduled', 'all'], true)) {
            $lane = 'ready';
        }

        $search = trim((string) $request->query('q', ''));
        $selectedId = $request->integer('client');

        $built = $this->queueService->build($search);
        $queue = $built['lanes'][$lane];

        // If default "ready" lane is empty but leads exist in other lanes and user didn't pick a lane explicitly, keep showing ready (with clear empty state + quick switch).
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

        if ($activeStub) {
            $activeClient = Client::query()
                ->with([
                    'contacts',
                    'notes.user',
                    'calls.contact',
                    'cpePredictionRuns' => fn ($q) => $q->latest()->limit(1),
                ])
                ->find($activeStub->id);

            if ($activeClient) {
                $activeClient->setAttribute('calling_lane', $activeStub->getAttribute('calling_lane'));
                $activeClient->setAttribute('cooldown_ends_at', $activeStub->getAttribute('cooldown_ends_at'));
            }

            $prevClientId = $activeIndex > 0 ? $queue->get($activeIndex - 1)?->id : null;
            $nextClientId = $activeIndex < ($queue->count() - 1) ? $queue->get($activeIndex + 1)?->id : null;
        }

        $stages = CpeStage::query()->where('active', true)->orderBy('sequence')->get();

        return view('calling-system.index', [
            'stats'         => $built['stats'],
            'cooldownHours' => $built['cooldown_hours'],
            'lane'          => $lane,
            'search'        => $search,
            'queue'         => $queue,
            'activeClient'  => $activeClient,
            'activeIndex'   => $activeIndex,
            'prevClientId'  => $prevClientId,
            'nextClientId'  => $nextClientId,
            'stages'        => $stages,
            'stageMap'      => $stages->keyBy('stage_key'),
            'checkpoints'   => config('cpe_checkpoints', []),
            'buckets'       => config('cct.buckets', []),
        ]);
    }

    public function logCall(Request $request, Client $client): RedirectResponse
    {
        $bucketKeys = array_keys(config('cct.buckets', []));

        $validated = $request->validate([
            'answered'             => ['required', 'boolean'],
            'contact_id'           => ['nullable', 'integer', Rule::exists('client_contacts', 'id')->where('client_id', $client->id)],
            'outcome'              => ['nullable', 'string', 'max:120'],
            'notes'                => ['nullable', 'string', 'max:5000'],
            'copy_to_shared_notes' => ['nullable', 'boolean'],
            'call_urgency'         => ['nullable', 'integer', 'min:1', 'max:10'],
            'due_date'             => ['nullable', 'date'],
            'move_to'              => ['nullable', 'string', Rule::in(array_merge(['stay'], $bucketKeys))],
            'wait_months'          => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $answered = (bool) $validated['answered'];
        $moveTo = $validated['move_to'] ?? 'stay';
        $user = $request->user();
        $autoMovedToVisit = false;

        DB::transaction(function () use ($request, $client, $validated, $answered, $moveTo, $user, &$autoMovedToVisit): void {
            $contact = isset($validated['contact_id'])
                ? $client->contacts()->find($validated['contact_id'])
                : $client->contacts()->first();

            $client->calls()->create([
                'user_id'      => $user?->id,
                'contact_id'   => $contact?->id,
                'direction'    => 'outbound',
                'answered'     => $answered,
                'outcome'      => filled($validated['outcome'] ?? null) ? trim($validated['outcome']) : ($answered ? 'Answered' : 'No Answer'),
                'phone_dialed' => $contact?->phone,
                'notes'        => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
                'called_at'    => now(),
            ]);

            $newCallCount = (int) $client->call_count + 1;
            $newMissedCount = $answered ? (int) $client->missed_call_count : ((int) $client->missed_call_count + 1);

            $clientUpdates = [
                'call_count'        => $newCallCount,
                'missed_call_count' => $newMissedCount,
                'last_called_at'    => now(),
            ];

            if (array_key_exists('call_urgency', $validated) && $validated['call_urgency'] !== null) {
                $clientUpdates['call_urgency'] = (int) $validated['call_urgency'];
            }

            if (array_key_exists('due_date', $validated) && filled($validated['due_date'])) {
                $clientUpdates['due_date'] = $validated['due_date'];
                $clientUpdates['due_stage_trigger'] = null;
            } elseif ($moveTo === 'stay') {
                // Clear past due_date once called so cooldown can take effect cleanly unless rescheduled
                if ($client->due_date !== null && $client->due_date->lte(now()->startOfDay())) {
                    $clientUpdates['due_date'] = null;
                }
            }

            $client->forceFill($clientUpdates)->save();

            // Optional copy to shared client_notes timeline
            if ($request->boolean('copy_to_shared_notes') && filled($validated['notes'] ?? null)) {
                $statusTag = $answered ? 'Call Answered' : 'Missed Call';
                $outcomePart = filled($validated['outcome'] ?? null) ? ' — '.e(trim($validated['outcome'])) : '';
                $body = "<p><b>{$statusTag}{$outcomePart}:</b> ".e(trim($validated['notes'])).'</p>';

                $client->notes()->create([
                    'user_id' => $user?->id,
                    'context' => 'calling',
                    'body'    => $body,
                ]);
            }

            // Explicit transfer requested by caller
            if ($moveTo !== 'stay' && $moveTo !== $client->bucket) {
                $this->transferService->transfer(
                    client: $client->fresh(),
                    toBucket: $moveTo,
                    user: $user,
                    source: 'calling_outcome',
                    reason: filled($validated['outcome'] ?? null) ? trim($validated['outcome']) : 'Moved from Calling System.',
                    waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
                );

                return;
            }

            // Automatic 5-missed-calls rule -> Visit in Person
            if (! $answered && $newMissedCount >= CallingQueueService::MAX_MISSED_CALLS_BEFORE_VISIT) {
                $autoMovedToVisit = true;
                $this->transferService->transfer(
                    client: $client->fresh(),
                    toBucket: 'visit_in_person',
                    user: $user,
                    source: 'calling_5_miss_rule',
                    reason: 'Auto-moved to Visit in Person after 5 missed calls.',
                );
            }
        });

        $name = $client->display_name;

        if ($moveTo !== 'stay' && $moveTo !== 'calling_system') {
            $destLabel = config("cct.buckets.{$moveTo}", $moveTo);

            return redirect()
                ->route('calling-system.index', $this->preservedParams($request, null))
                ->with('status', "Call logged for \"{$name}\" and moved to {$destLabel}.");
        }

        if ($autoMovedToVisit) {
            return redirect()
                ->route('calling-system.index', $this->preservedParams($request, null))
                ->with('status', "5th missed call logged for \"{$name}\" — automatically moved to Visit in Person.");
        }

        return redirect()
            ->route('calling-system.index', $this->preservedParams($request, null))
            ->with('status', ($answered ? 'Answered' : 'Missed')." call logged for \"{$name}\".");
    }

    public function updateMeta(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'call_urgency' => ['nullable', 'integer', 'min:1', 'max:10'],
            'due_date'     => ['nullable', 'date'],
        ]);

        $client->forceFill([
            'call_urgency' => $validated['call_urgency'] ?? null,
            'due_date'     => $validated['due_date'] ?? null,
        ])->save();

        return redirect()
            ->route('calling-system.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Urgency & callback schedule updated.');
    }

    public function storeNote(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:15000'],
        ]);

        $sanitized = HtmlSanitizer::sanitizeNote($validated['body']);
        if ($sanitized === null) {
            return redirect()
                ->route('calling-system.index', $this->preservedParams($request, $client->id))
                ->withErrors(['body' => 'Please enter note content before saving.']);
        }

        $client->notes()->create([
            'user_id' => $request->user()?->id,
            'context' => 'calling',
            'body'    => $sanitized,
        ]);

        return redirect()
            ->route('calling-system.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Shared note added.');
    }

    public function destroyNote(Request $request, Client $client, ClientNote $note): RedirectResponse
    {
        abort_unless((int) $note->client_id === (int) $client->id, 404);
        $note->delete();

        return redirect()
            ->route('calling-system.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Note deleted.');
    }

    public function correctStage(Request $request, Client $client): RedirectResponse
    {
        $this->ensureStagesSeeded();

        $validated = $request->validate([
            'actual_stage'      => ['required', 'string', Rule::exists('cpe_stages', 'stage_key')],
            'actual_completion' => ['nullable', 'integer', Rule::in(config('cct.stage_completion_values', [0, 25, 50, 75, 100]))],
        ]);

        $observation = $this->cpeProgression->recordFieldCorrection(
            client: $client,
            actualStageKey: $validated['actual_stage'],
            actualCompletion: (int) ($validated['actual_completion'] ?? 0),
            user: $request->user(),
        );

        $this->cpeSync->syncClient($client->fresh(), user: $request->user(), source: 'stage_correction', observation: $observation);

        return redirect()
            ->route('calling-system.index', $this->preservedParams($request, $client->id))
            ->with('status', 'Construction stage corrected & CPE re-synced.');
    }

    public function exportCsv(): StreamedResponse
    {
        $clients = Client::query()
            ->where('bucket', 'calling_system')
            ->with(['contacts', 'calls' => fn ($q) => $q->latest('called_at')->limit(1)])
            ->orderByDesc('call_urgency')
            ->orderBy('id')
            ->get();

        $stageLabels = CpeStage::query()->pluck('label', 'stage_key');
        $filename = 'calling-system-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($clients, $stageLabels) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Client / Project Name',
                'Address',
                'Primary Contact',
                'Role',
                'Phone',
                'Current Stage',
                'Stage %',
                'Projected Flooring Date',
                'Urgency',
                'Calls',
                'Missed',
                'Last Called',
                'Callback Date',
                'Latest Outcome',
            ]);

            foreach ($clients as $client) {
                $primary = $client->contacts->first();
                $lastCall = $client->calls->first();

                fputcsv($out, array_map([$this, 'safeCsvCell'], [
                    $client->display_name,
                    $client->site_address ?? '',
                    $primary?->name ?? '',
                    $primary?->display_role ?? '',
                    $primary?->phone ?? '',
                    $client->current_stage ? ($stageLabels[$client->current_stage] ?? $client->current_stage) : '',
                    $client->current_stage_completion !== null ? $client->current_stage_completion.'%' : '',
                    $client->projected_flooring_date?->toDateString() ?? '',
                    $client->call_urgency !== null ? (string) $client->call_urgency : '',
                    (string) $client->call_count,
                    (string) $client->missed_call_count,
                    $client->last_called_at?->format('Y-m-d H:i') ?? '',
                    $client->due_date?->toDateString() ?? '',
                    $lastCall?->outcome ?? '',
                ]));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function preservedParams(Request $request, ?int $clientId): array
    {
        return array_filter([
            'lane'   => $request->input('lane', $request->query('lane')),
            'q'      => $request->input('q', $request->query('q')),
            'client' => $clientId,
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

    public static function whatsappUrl(?string $phone): ?string
    {
        $digits = PhoneNumber::digits($phone);
        if (strlen($digits) < 10) {
            return null;
        }

        $intl = strlen($digits) === 10 ? '1'.$digits : $digits;

        return "https://wa.me/{$intl}";
    }
}
