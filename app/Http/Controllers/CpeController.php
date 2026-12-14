<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientObservation;
use App\Models\CpeMultiplierCategory;
use App\Models\CpeMultiplierOption;
use App\Models\CpePredictionRun;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use App\Services\Cpe\CpeSyncService;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CpeController extends Controller
{
    public function __construct(private readonly CpeSyncService $syncService)
    {
    }

    public function index(Request $request): View
    {
        $this->ensureCatalogSeeded();

        $tab = (string) $request->query('tab', 'settings');
        if (! in_array($tab, ['settings', 'stages', 'multipliers', 'calibration'], true)) {
            $tab = 'settings';
        }

        $settings = CpeSetting::query()->orderBy('id')->get();
        $stages = CpeStage::query()->orderBy('sequence')->get();
        $categories = CpeMultiplierCategory::query()
            ->with(['options' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        $syncBuckets = config('cct.cpe_sync_buckets', []);
        $stats = [
            'synced'      => Client::query()->whereIn('bucket', $syncBuckets)->where('cpe_sync_status', 'synced')->count(),
            'incomplete'  => Client::query()->whereIn('bucket', $syncBuckets)->where('cpe_sync_status', 'incomplete')->count(),
            'runs'        => CpePredictionRun::query()->count(),
            'corrections' => ClientObservation::query()->where('source', 'stage_correction')->count(),
        ];

        $corrections = ClientObservation::query()
            ->with('client')
            ->where('source', 'stage_correction')
            ->latest('observed_at')
            ->limit(30)
            ->get();

        return view('cpe.index', [
            'tab'         => $tab,
            'stats'       => $stats,
            'settings'    => $settings,
            'stages'      => $stages,
            'stageMap'    => $stages->keyBy('stage_key'),
            'categories'  => $categories,
            'corrections' => $corrections,
            'checkpoints' => config('cpe_checkpoints', []),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'settings'                       => ['required', 'array'],
            'settings.total_project_days'    => ['required', 'numeric', 'min:14', 'max:1500'],
            'settings.flooring_start_percent'=> ['required', 'numeric', 'min:0.10', 'max:1.00'],
            'settings.unit_multiplier_rate'  => ['required', 'numeric', 'min:0', 'max:2.00'],
            'settings.max_total_multiplier'  => ['required', 'numeric', 'min:1.00', 'max:20.00'],
            'settings.calling_cooldown_hours'=> ['required', 'numeric', 'min:0', 'max:720'],
        ]);

        foreach ($validated['settings'] as $key => $value) {
            CpeSetting::query()->where('key', $key)->update(['value' => (float) $value]);
        }

        if ($request->boolean('resync_after_save')) {
            $stats = $this->syncService->syncAll('settings_update');

            return redirect()
                ->route('cpe.index', ['tab' => 'settings'])
                ->with('status', "Core CPE settings saved and re-synced {$stats['synced']} active clients.");
        }

        return redirect()
            ->route('cpe.index', ['tab' => 'settings'])
            ->with('status', 'Core CPE settings updated.');
    }

    public function updateStages(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'stages'                 => ['required', 'array'],
            'stages.*.label'         => ['required', 'string', 'max:80'],
            'stages.*.sequence'      => ['required', 'integer', 'min:1', 'max:100'],
            'stages.*.start_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'stages.*.end_percent'   => ['required', 'numeric', 'min:0', 'max:100'],
            'stages.*.active'        => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['stages'] as $id => $row) {
                $start = round(((float) $row['start_percent']) / 100, 4);
                $end = round(((float) $row['end_percent']) / 100, 4);
                if ($end < $start) {
                    $end = $start;
                }

                CpeStage::query()->where('id', (int) $id)->update([
                    'label'         => trim($row['label']),
                    'sequence'      => (int) $row['sequence'],
                    'start_percent' => $start,
                    'end_percent'   => $end,
                    'active'        => ! empty($row['active']),
                ]);
            }
        });

        return redirect()
            ->route('cpe.index', ['tab' => 'stages'])
            ->with('status', 'Construction stages updated.');
    }

    public function updateMultipliers(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'options'              => ['required', 'array'],
            'options.*.label'      => ['required', 'string', 'max:120'],
            'options.*.multiplier' => ['required', 'numeric', 'min:0.10', 'max:10.00'],
            'options.*.active'     => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['options'] as $id => $row) {
                CpeMultiplierOption::query()->where('id', (int) $id)->update([
                    'label'      => trim($row['label']),
                    'multiplier' => round((float) $row['multiplier'], 3),
                    'active'     => ! empty($row['active']),
                ]);
            }
        });

        return redirect()
            ->route('cpe.index', ['tab' => 'multipliers'])
            ->with('status', 'CPE multiplier weights updated.');
    }

    public function syncNow(): RedirectResponse
    {
        $this->ensureCatalogSeeded();
        $stats = $this->syncService->syncAll('manual_sync');

        return redirect()
            ->route('cpe.index')
            ->with('status', "CPE sync complete: {$stats['synced']} synced, {$stats['incomplete']} awaiting stage ({$stats['total']} total checked).");
    }

    public function exportCorrectionsCsv(): StreamedResponse
    {
        $observations = ClientObservation::query()
            ->with('client')
            ->where('source', 'stage_correction')
            ->orderBy('observed_at')
            ->get();

        $filename = 'cpe-training-corrections-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($observations) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'observation_id',
                'client_id',
                'observed_at',
                'days_since_anchor',
                'predicted_stage',
                'predicted_stage_completion',
                'actual_stage',
                'actual_stage_completion',
                'work_activity_level',
                'materials_status',
                'builder_type',
                'visible_bottlenecks',
                'stories',
                'square_footage',
                'number_of_units',
                'lot_type',
                'neighborhood_type',
                'architectural_complexity',
            ]);

            foreach ($observations as $obs) {
                $snap = $obs->input_snapshot ?? [];
                fputcsv($out, [
                    $obs->id,
                    $obs->client_id,
                    $obs->observed_at?->toIso8601String(),
                    $obs->days_since_anchor,
                    $obs->predicted_stage,
                    $obs->predicted_stage_completion,
                    $obs->observed_stage,
                    $obs->observed_stage_completion,
                    $snap['work_activity_level'] ?? '',
                    $snap['materials_status'] ?? '',
                    $snap['builder_type'] ?? '',
                    is_array($snap['visible_bottlenecks'] ?? null) ? implode('|', $snap['visible_bottlenecks']) : '',
                    $snap['stories'] ?? '',
                    $snap['square_footage'] ?? '',
                    $snap['number_of_units'] ?? 1,
                    $snap['lot_type'] ?? '',
                    $snap['neighborhood_type'] ?? '',
                    $snap['architectural_complexity'] ?? '',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function ensureCatalogSeeded(): void
    {
        if (! CpeStage::query()->exists() || ! CpeMultiplierCategory::query()->exists() || ! CpeSetting::query()->exists()) {
            app(CpeSeeder::class)->run();
        }
    }
}
