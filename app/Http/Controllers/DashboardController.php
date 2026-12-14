<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientCall;
use App\Models\ClientNote;
use App\Models\ClientObservation;
use App\Models\ClientTransfer;
use App\Models\CpeStage;
use App\Models\EntryImportRow;
use App\Services\CallingQueueService;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly CallingQueueService $callingQueue)
    {
    }

    public function index(): View
    {
        if (! CpeStage::query()->exists()) {
            app(CpeSeeder::class)->run();
        }

        $today = Carbon::today();
        $todayStr = $today->toDateString();
        $weekEndStr = $today->copy()->addDays(7)->toDateString();
        $radarEndStr = $today->copy()->addDays(60)->toDateString();
        $radar45Str = $today->copy()->addDays(45)->toDateString();
        $sevenDaysAgo = now()->subDays(7);

        $stages = CpeStage::query()->orderBy('sequence')->get()->keyBy('stage_key');
        $buckets = config('cct.buckets', []);
        $salesStages = config('cct.sales_stages', []);
        $syncBuckets = config('cct.cpe_sync_buckets', []);

        // 1. Live Calling Queue stats & top ready leads
        $callingBuilt = $this->callingQueue->build();
        $readyToCall = $callingBuilt['lanes']['ready']->take(8);

        // 2. Sales Manager due / overdue items
        $salesBase = Client::query()->where('bucket', 'current_clients');
        $salesOverdueCount = (clone $salesBase)->whereNotNull('due_date')->whereDate('due_date', '<', $todayStr)->count();
        $salesTodayCount = (clone $salesBase)->whereDate('due_date', '=', $todayStr)->count();
        $pipelineTotalValue = (float) (clone $salesBase)->sum('project_value');
        $currentClientsCount = (clone $salesBase)->count();

        $salesActionQueue = Client::query()
            ->where('bucket', 'current_clients')
            ->with(['contacts'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $weekEndStr)
            ->orderBy('due_date')
            ->orderByDesc('project_value')
            ->limit(8)
            ->get();

        // 3. Visit in Person due & Wait for Development ready/expiring
        $visitsDue = Client::query()
            ->where('bucket', 'visit_in_person')
            ->with(['contacts'])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC')
            ->orderByDesc('cpe_overall_percent')
            ->limit(5)
            ->get();

        $waitReadyCount = Client::query()
            ->where('bucket', 'wait_for_development')
            ->whereNotNull('wait_until_date')
            ->whereDate('wait_until_date', '<=', $todayStr)
            ->count();

        $waitExpiring = Client::query()
            ->where('bucket', 'wait_for_development')
            ->whereNotNull('wait_until_date')
            ->orderBy('wait_until_date')
            ->limit(5)
            ->get();

        // 4. CPE Flooring Radar (active CPE-synced sites hitting flooring within next 60 days or already ready)
        $flooringRadar = Client::query()
            ->whereIn('bucket', $syncBuckets)
            ->whereNotNull('projected_flooring_date')
            ->whereDate('projected_flooring_date', '<=', $radarEndStr)
            ->orderBy('projected_flooring_date')
            ->orderByDesc('project_value')
            ->limit(10)
            ->get();

        $flooringWithin45Count = Client::query()
            ->whereIn('bucket', $syncBuckets)
            ->whereNotNull('projected_flooring_date')
            ->whereDate('projected_flooring_date', '<=', $radar45Str)
            ->count();

        // Upcoming 3-month flooring forecast (count + $ value per month)
        $monthlyForecast = [];
        for ($m = 0; $m < 3; $m++) {
            $monthStart = $today->copy()->startOfMonth()->addMonths($m);
            $monthEnd = $monthStart->copy()->endOfMonth();
            $monthClients = Client::query()
                ->whereIn('bucket', $syncBuckets)
                ->whereNotNull('projected_flooring_date')
                ->whereBetween('projected_flooring_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->get(['id', 'project_value']);

            $monthlyForecast[] = [
                'label' => $monthStart->format('M Y'),
                'count' => $monthClients->count(),
                'value' => (float) $monthClients->sum('project_value'),
            ];
        }

        // 5. Sales Pipeline 5-stage breakdown
        $pipelineBreakdown = [];
        $maxStageValue = 1.0;
        $maxStageCount = 1;

        foreach ($salesStages as $stageKey => $stageLabel) {
            $rows = Client::query()
                ->where('bucket', 'current_clients')
                ->where('sales_stage', $stageKey)
                ->get(['id', 'project_value']);

            $count = $rows->count();
            $value = (float) $rows->sum('project_value');
            $maxStageValue = max($maxStageValue, $value);
            $maxStageCount = max($maxStageCount, $count);

            $pipelineBreakdown[] = [
                'key'   => $stageKey,
                'label' => $stageLabel,
                'count' => $count,
                'value' => $value,
            ];
        }

        foreach ($pipelineBreakdown as &$row) {
            $row['value_pct'] = $maxStageValue > 0 ? (int) round(($row['value'] / $maxStageValue) * 100) : 0;
            $row['count_pct'] = $maxStageCount > 0 ? (int) round(($row['count'] / $maxStageCount) * 100) : 0;
        }
        unset($row);

        // 6. Full Suite Bucket Counts
        $rawBucketCounts = Client::query()
            ->selectRaw('bucket, COUNT(*) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $trashedCount = Client::withTrashed()
            ->where(fn ($q) => $q->whereNotNull('deleted_at')->orWhere('bucket', 'trashed'))
            ->count();

        $suiteDistribution = [
            ['key' => 'current_clients', 'label' => 'Sales Manager', 'count' => (int) ($rawBucketCounts['current_clients'] ?? 0), 'url' => route('sales-manager.index'), 'tone' => 'brand'],
            ['key' => 'calling_system', 'label' => 'Calling System', 'count' => (int) ($rawBucketCounts['calling_system'] ?? 0), 'url' => route('calling-system.index'), 'tone' => 'emerald'],
            ['key' => 'visit_in_person', 'label' => 'Visit in Person', 'count' => (int) ($rawBucketCounts['visit_in_person'] ?? 0), 'url' => route('sections.index', ['section' => 'visit-in-person']), 'tone' => 'sky'],
            ['key' => 'wait_for_development', 'label' => 'Wait for Dev', 'count' => (int) ($rawBucketCounts['wait_for_development'] ?? 0), 'url' => route('sections.index', ['section' => 'wait-for-development']), 'tone' => 'amber'],
            ['key' => 'future', 'label' => 'Future Clients', 'count' => (int) ($rawBucketCounts['future'] ?? 0), 'url' => route('sections.index', ['section' => 'future']), 'tone' => 'indigo'],
            ['key' => 'entries', 'label' => 'Unsorted Entries', 'count' => (int) ($rawBucketCounts['entries'] ?? 0), 'url' => route('entries.index', ['bucket' => 'entries']), 'tone' => 'slate'],
            ['key' => 'trashed', 'label' => 'Trashed', 'count' => $trashedCount, 'url' => route('sections.index', ['section' => 'trashed']), 'tone' => 'rose'],
        ];

        // 7. Calling & Activity Pulse
        $totalCalls = ClientCall::query()->count();
        $answeredCalls = ClientCall::query()->where('answered', true)->count();
        $calls7d = ClientCall::query()->where('called_at', '>=', $sevenDaysAgo)->count();
        $newSites7d = Client::query()->where('created_at', '>=', $sevenDaysAgo)->count();
        $correctionsCount = ClientObservation::query()->where('source', 'stage_correction')->count();
        $pendingCsvRows = EntryImportRow::query()->where('status', 'pending')->count();

        $activityPulse = [
            'total_calls'   => $totalCalls,
            'calls_7d'      => $calls7d,
            'answer_rate'   => $totalCalls > 0 ? (int) round(($answeredCalls / $totalCalls) * 100) : 0,
            'new_sites_7d'  => $newSites7d,
            'corrections'   => $correctionsCount,
        ];

        $recentNotes = ClientNote::query()
            ->with('client')
            ->whereHas('client')
            ->latest()
            ->limit(6)
            ->get();

        $recentTransfers = ClientTransfer::query()
            ->with('client')
            ->whereHas('client')
            ->latest('transferred_at')
            ->limit(6)
            ->get();

        $kpis = [
            'action_today'     => $salesOverdueCount + $salesTodayCount + $waitReadyCount,
            'sales_overdue'    => $salesOverdueCount,
            'sales_today'      => $salesTodayCount,
            'ready_to_call'    => $callingBuilt['stats']['ready'],
            'flooring_45d'     => $flooringWithin45Count,
            'pipeline_value'   => $pipelineTotalValue,
            'current_count'    => $currentClientsCount,
            'pending_csv_rows' => $pendingCsvRows,
            'total_clients'    => Client::query()->count(),
        ];

        return view('dashboard.index', [
            'today'             => $today,
            'kpis'              => $kpis,
            'salesActionQueue'  => $salesActionQueue,
            'readyToCall'       => $readyToCall,
            'visitsDue'         => $visitsDue,
            'waitExpiring'      => $waitExpiring,
            'flooringRadar'     => $flooringRadar,
            'monthlyForecast'   => $monthlyForecast,
            'pipelineBreakdown' => $pipelineBreakdown,
            'suiteDistribution' => $suiteDistribution,
            'activityPulse'     => $activityPulse,
            'recentNotes'       => $recentNotes,
            'recentTransfers'   => $recentTransfers,
            'stageMap'          => $stages,
            'buckets'           => $buckets,
        ]);
    }

    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.$q.'%';
        $buckets = config('cct.buckets', []);
        $stageMap = CpeStage::query()->pluck('label', 'stage_key');

        $matches = Client::query()
            ->with('contacts')
            ->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('site_address', 'like', $like)
                    ->orWhereHas('contacts', function ($c) use ($like) {
                        $c->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('role_label', 'like', $like);
                    });
            })
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(function (Client $c) use ($buckets, $stageMap): array {
                $primary = $c->contacts->first();
                $workspaceUrl = match ($c->bucket) {
                    'current_clients' => route('sales-manager.index', ['client' => $c->id]),
                    'calling_system'  => route('calling-system.index', ['lane' => 'all', 'client' => $c->id]),
                    default           => route('entries.show', $c),
                };

                return [
                    'id'           => $c->id,
                    'name'         => $c->display_name,
                    'address'      => $c->site_address,
                    'bucket_label' => $buckets[$c->bucket] ?? $c->bucket,
                    'stage_label'  => $c->current_stage ? ($stageMap[$c->current_stage] ?? $c->current_stage) : null,
                    'contact'      => $primary ? trim(($primary->name ?: '').' '.($primary->phone ?: '')) : null,
                    'profile_url'  => route('entries.show', $c),
                    'workspace_url'=> $workspaceUrl,
                ];
            })
            ->values();

        return response()->json(['results' => $matches]);
    }
}
