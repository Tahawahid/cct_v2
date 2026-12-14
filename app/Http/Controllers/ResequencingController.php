<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CpeStage;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeProgressionService;
use App\Services\Cpe\CpeSyncService;
use App\Support\HtmlSanitizer;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResequencingController extends Controller
{
    /** @var array<string, array{bucket: string, title: string, subtitle: string, cpe_synced: bool}> */
    private const SECTION_META = [
        'visit-in-person' => [
            'bucket'     => 'visit_in_person',
            'title'      => 'Visit in Person',
            'subtitle'   => 'CPE-synced field visit list — sites needing an in-person drop-by or 5-missed-call leads.',
            'cpe_synced' => true,
        ],
        'wait-for-development' => [
            'bucket'     => 'wait_for_development',
            'title'      => 'Wait for Development',
            'subtitle'   => 'Early cleared lots on a simple month timer — promote to Visit, Calling, or Sales once ready.',
            'cpe_synced' => false,
        ],
        'future' => [
            'bucket'     => 'future',
            'title'      => 'Future Clients',
            'subtitle'   => 'Static directory of repeat builders, developers, and designers for upcoming builds.',
            'cpe_synced' => false,
        ],
        'trashed' => [
            'bucket'     => 'trashed',
            'title'      => 'Trashed',
            'subtitle'   => 'Archived sites — restore back to their previous section anytime or permanently delete.',
            'cpe_synced' => false,
        ],
    ];

    public function __construct(
        private readonly ClientTransferService $transferService,
        private readonly CpeProgressionService $cpeProgression,
        private readonly CpeSyncService $cpeSync,
    ) {
    }

    public function index(Request $request, string $section): View
    {
        $meta = $this->resolveSection($section);
        $this->ensureStagesSeeded();

        $search = trim((string) $request->query('q', ''));
        $bucket = $meta['bucket'];
        $today = Carbon::today();

        $query = $bucket === 'trashed'
            ? Client::withTrashed()->where(function ($q) {
                $q->whereNotNull('deleted_at')->orWhere('bucket', 'trashed');
            })
            : Client::query()->where('bucket', $bucket);

        $query->with([
            'contacts',
            'notes' => fn ($q) => $q->latest()->limit(1),
        ])->withCount(['contacts', 'notes', 'calls']);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('site_address', 'like', $like)
                    ->orWhereHas('contacts', function ($c) use ($like) {
                        $c->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('role_label', 'like', $like);
                    });
            });
        }

        if ($bucket === 'wait_for_development') {
            $query->orderByRaw('CASE WHEN wait_until_date IS NULL THEN 1 ELSE 0 END, wait_until_date ASC');
        } elseif ($bucket === 'visit_in_person') {
            $query->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC')
                ->orderByDesc('cpe_overall_percent')
                ->orderByDesc('id');
        } elseif ($bucket === 'trashed') {
            $query->orderByDesc('deleted_at')->orderByDesc('updated_at');
        } else {
            $query->orderByDesc('project_value')->orderByDesc('updated_at');
        }

        $clients = $query->paginate(25)->withQueryString();

        // Section-specific summary stats
        $stats = $this->sectionStats($bucket, $today);
        $stages = CpeStage::query()->where('active', true)->orderBy('sequence')->get();

        return view('sections.index', [
            'section'  => $section,
            'meta'     => $meta,
            'clients'  => $clients,
            'stats'    => $stats,
            'search'   => $search,
            'stages'   => $stages,
            'stageMap' => $stages->keyBy('stage_key'),
            'buckets'  => config('cct.buckets', []),
            'today'    => $today,
        ]);
    }

    public function transfer(Request $request, string $section, Client $client): RedirectResponse
    {
        $this->resolveSection($section);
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
            source: "section_{$section}",
            reason: $validated['reason'] ?? null,
            waitMonths: isset($validated['wait_months']) ? (int) $validated['wait_months'] : null,
        );

        $label = config("cct.buckets.{$toBucket}", $toBucket);

        return redirect()
            ->route('sections.index', ['section' => $section, 'q' => $request->input('q')])
            ->with('status', "Moved \"{$name}\" to {$label}.");
    }

    /**
     * Quick inline site visit log for Visit in Person: updates stage/CPE, adds shared note, optional transfer.
     */
    public function logVisit(Request $request, Client $client): RedirectResponse
    {
        $this->ensureStagesSeeded();
        $bucketKeys = array_keys(config('cct.buckets', []));

        $validated = $request->validate([
            'actual_stage'      => ['nullable', 'string', Rule::exists('cpe_stages', 'stage_key')],
            'actual_completion' => ['nullable', 'integer', Rule::in(config('cct.stage_completion_values', [0, 25, 50, 75, 100]))],
            'note'              => ['nullable', 'string', 'max:5000'],
            'due_date'          => ['nullable', 'date'],
            'move_to'           => ['nullable', 'string', Rule::in(array_merge(['stay'], $bucketKeys))],
        ]);

        $user = $request->user();
        $observation = null;

        if (filled($validated['actual_stage'] ?? null)) {
            $observation = $this->cpeProgression->recordFieldCorrection(
                client: $client,
                actualStageKey: $validated['actual_stage'],
                actualCompletion: (int) ($validated['actual_completion'] ?? 0),
                user: $user,
                notes: filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            );
        }

        if (filled($validated['note'] ?? null)) {
            $sanitized = HtmlSanitizer::sanitizeNote('<p>'.e(trim($validated['note'])).'</p>');
            if ($sanitized !== null) {
                $client->notes()->create([
                    'user_id' => $user?->id,
                    'context' => 'visit',
                    'body'    => $sanitized,
                ]);
            }
        }

        if (array_key_exists('due_date', $validated) && filled($validated['due_date'])) {
            $client->forceFill(['due_date' => $validated['due_date']])->save();
        }

        $moveTo = $validated['move_to'] ?? 'stay';
        if ($moveTo !== 'stay' && $moveTo !== $client->bucket) {
            $this->transferService->transfer(
                client: $client->fresh(),
                toBucket: $moveTo,
                user: $user,
                source: 'site_visit',
                reason: filled($validated['note'] ?? null) ? mb_strimwidth(trim($validated['note']), 0, 200, '...') : 'Logged site visit.',
                observation: $observation,
            );
            $destLabel = config("cct.buckets.{$moveTo}", $moveTo);

            return redirect()
                ->route('sections.index', ['section' => 'visit-in-person'])
                ->with('status', "Site visit logged for \"{$client->display_name}\" and moved to {$destLabel}.");
        }

        $this->cpeSync->syncClient($client->fresh(), user: $user, source: 'site_visit', observation: $observation);

        return redirect()
            ->route('sections.index', ['section' => 'visit-in-person'])
            ->with('status', "Site visit logged for \"{$client->display_name}\".");
    }

    /**
     * Extend Wait for Development follow-up timer by N months from today.
     */
    public function extendWait(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:60'],
        ]);

        $newDate = Carbon::today()->addMonths((int) $validated['months'])->toDateString();
        $client->forceFill([
            'wait_until_date' => $newDate,
            'due_date'        => $newDate,
        ])->save();

        return redirect()
            ->route('sections.index', ['section' => 'wait-for-development'])
            ->with('status', "Extended \"{$client->display_name}\" wait timer to ".Carbon::parse($newDate)->format('M j, Y').'.');
    }

    /**
     * Restore a trashed client back to its previous_bucket (or entries).
     */
    public function restore(Request $request, int $clientId): RedirectResponse
    {
        $client = Client::withTrashed()->findOrFail($clientId);
        $targetBucket = filled($client->previous_bucket) && $client->previous_bucket !== 'trashed'
            ? (string) $client->previous_bucket
            : 'entries';

        if ($client->trashed()) {
            $client->restore();
        }

        $this->transferService->transfer(
            client: $client->fresh(),
            toBucket: $targetBucket,
            user: $request->user(),
            source: 'trash_restore',
            reason: 'Restored from Trash.',
        );

        $label = config("cct.buckets.{$targetBucket}", $targetBucket);

        return redirect()
            ->route('sections.index', ['section' => 'trashed'])
            ->with('status', "Restored \"{$client->display_name}\" back to {$label}.");
    }

    /**
     * Permanently delete a trashed client and clean up its files.
     */
    public function forceDestroy(int $clientId): RedirectResponse
    {
        $client = Client::withTrashed()->findOrFail($clientId);
        $name = $client->display_name;
        $client->forceDelete();

        return redirect()
            ->route('sections.index', ['section' => 'trashed'])
            ->with('status', "Permanently deleted \"{$name}\".");
    }

    public function exportCsv(string $section): StreamedResponse
    {
        $meta = $this->resolveSection($section);
        $bucket = $meta['bucket'];

        $query = $bucket === 'trashed'
            ? Client::withTrashed()->where(function ($q) {
                $q->whereNotNull('deleted_at')->orWhere('bucket', 'trashed');
            })
            : Client::query()->where('bucket', $bucket);

        $clients = $query->with(['contacts', 'notes' => fn ($q) => $q->latest()->limit(1)])->latest()->get();
        $stageLabels = CpeStage::query()->pluck('label', 'stage_key');
        $filename = "{$section}-".now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($clients, $stageLabels, $bucket) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Client / Project Name',
                'Address',
                'Primary Contact',
                'Role',
                'Phone',
                'Email',
                'Construction Stage',
                'Stage %',
                'Projected Flooring Date',
                $bucket === 'wait_for_development' ? 'Wait Until Date' : 'Due Date',
                'Latest Shared Note',
            ]);

            foreach ($clients as $client) {
                $primary = $client->contacts->first();
                $latestNote = $client->notes->first();

                fputcsv($out, array_map([$this, 'safeCsvCell'], [
                    $client->display_name,
                    $client->site_address ?? '',
                    $primary?->name ?? '',
                    $primary?->display_role ?? '',
                    $primary?->phone ?? '',
                    $primary?->email ?? '',
                    $client->current_stage ? ($stageLabels[$client->current_stage] ?? $client->current_stage) : '',
                    $client->current_stage_completion !== null ? $client->current_stage_completion.'%' : '',
                    $client->projected_flooring_date?->toDateString() ?? '',
                    $bucket === 'wait_for_development'
                        ? ($client->wait_until_date?->toDateString() ?? '')
                        : ($client->due_date?->toDateString() ?? ''),
                    $latestNote ? trim(strip_tags($latestNote->body)) : '',
                ]));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{bucket: string, title: string, subtitle: string, cpe_synced: bool}
     */
    private function resolveSection(string $section): array
    {
        abort_unless(array_key_exists($section, self::SECTION_META), 404);

        return self::SECTION_META[$section];
    }

    /**
     * @return array<int, array{label: string, value: string|int, tone: string}>
     */
    private function sectionStats(string $bucket, Carbon $today): array
    {
        if ($bucket === 'visit_in_person') {
            $base = Client::query()->where('bucket', 'visit_in_person');

            return [
                ['label' => 'Total Visits', 'value' => (clone $base)->count(), 'tone' => 'slate'],
                ['label' => 'Due Today / Overdue', 'value' => (clone $base)->whereNotNull('due_date')->whereDate('due_date', '<=', $today->toDateString())->count(), 'tone' => 'rose'],
                ['label' => 'CPE Synced', 'value' => (clone $base)->where('cpe_sync_status', 'synced')->count(), 'tone' => 'emerald'],
                ['label' => 'Flooring Within 45d', 'value' => (clone $base)->whereNotNull('projected_flooring_date')->whereDate('projected_flooring_date', '<=', $today->copy()->addDays(45)->toDateString())->count(), 'tone' => 'amber'],
            ];
        }

        if ($bucket === 'wait_for_development') {
            $base = Client::query()->where('bucket', 'wait_for_development');

            return [
                ['label' => 'Waiting Sites', 'value' => (clone $base)->count(), 'tone' => 'slate'],
                ['label' => 'Ready to Re-Check', 'value' => (clone $base)->whereNotNull('wait_until_date')->whereDate('wait_until_date', '<=', $today->toDateString())->count(), 'tone' => 'rose'],
                ['label' => 'Due Within 30 Days', 'value' => (clone $base)->whereNotNull('wait_until_date')->whereDate('wait_until_date', '>', $today->toDateString())->whereDate('wait_until_date', '<=', $today->copy()->addDays(30)->toDateString())->count(), 'tone' => 'amber'],
            ];
        }

        if ($bucket === 'future') {
            $base = Client::query()->where('bucket', 'future');

            return [
                ['label' => 'Future Builders / Clients', 'value' => (clone $base)->count(), 'tone' => 'slate'],
                ['label' => 'With Phone / Contact', 'value' => (clone $base)->whereHas('contacts')->count(), 'tone' => 'emerald'],
            ];
        }

        // Trashed
        $base = Client::withTrashed()->where(function ($q) {
            $q->whereNotNull('deleted_at')->orWhere('bucket', 'trashed');
        });

        return [
            ['label' => 'Trashed Sites', 'value' => (clone $base)->count(), 'tone' => 'rose'],
        ];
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
