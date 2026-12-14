<?php

namespace App\Services\Cpe;

use App\Models\CpeMultiplierCategory;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CpeCalculator
{
    public function __construct(private readonly CpeTimelineBuilder $timelineBuilder)
    {
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     input_snapshot: array<string, mixed>,
     *     settings_snapshot: array<string, float>,
     *     stage: array<string, mixed>,
     *     stage_completion: int,
     *     multiplier_breakdown: array<int, array<string, mixed>>,
     *     raw_multiplier: float,
     *     total_multiplier: float,
     *     current_overall_percent: float,
     *     projected_days: int,
     *     total_scaled_days: int,
     *     projected_flooring_date: string,
     *     timeline: array<string, mixed>
     * }
     */
    public function calculate(array $input, Carbon|string|null $asOf = null): array
    {
        $settings = $this->settings();
        $stage = $this->resolveStage($input['current_stage'] ?? null);
        $completion = $this->resolveCompletion($input['current_stage_completion'] ?? 0);

        $currentOverallPercent = $stage['start_percent']
            + (($completion / 100) * ($stage['end_percent'] - $stage['start_percent']));

        $multiplierBreakdown = $this->multiplierBreakdown($input);
        $multiplierBreakdown[] = $this->unitMultiplierBreakdown($input, $settings['unit_multiplier_rate']);

        $rawMultiplier = array_reduce(
            $multiplierBreakdown,
            static fn (float $carry, array $item): float => $carry * (float) $item['multiplier'],
            1.0
        );

        $maxMultiplier = max(1.0, (float) $settings['max_total_multiplier']);
        $totalMultiplier = min($maxMultiplier, max(0.25, $rawMultiplier));

        $totalScaledDays = max(1, (int) ceil($settings['total_project_days'] * $totalMultiplier));
        $remainingProgress = max(0.0, $settings['flooring_start_percent'] - $currentOverallPercent);
        $projectedDays = (int) ceil($remainingProgress * $totalScaledDays);

        $baseDate = $asOf instanceof Carbon
            ? $asOf->copy()->startOfDay()
            : Carbon::parse($asOf ?? now())->startOfDay();

        $timeline = $this->timelineBuilder->build(
            currentOverallPercent: $currentOverallPercent,
            totalScaledDays: $totalScaledDays,
            asOf: $baseDate,
            currentStageKey: $stage['stage_key'],
            currentStageCompletion: $completion,
        );

        return [
            'input_snapshot'          => $this->inputSnapshot($input, $completion),
            'settings_snapshot'       => $settings,
            'stage'                   => $stage,
            'stage_completion'        => $completion,
            'multiplier_breakdown'    => $multiplierBreakdown,
            'raw_multiplier'          => round($rawMultiplier, 4),
            'total_multiplier'        => round($totalMultiplier, 4),
            'current_overall_percent' => round($currentOverallPercent, 4),
            'projected_days'          => $projectedDays,
            'total_scaled_days'       => $totalScaledDays,
            'projected_flooring_date' => $baseDate->copy()->addDays($projectedDays)->toDateString(),
            'timeline'                => $timeline,
        ];
    }

    /**
     * @return array<string, float>
     */
    public function settings(): array
    {
        /** @var array<string, float> $defaults */
        $defaults = config('cct.cpe.defaults', [
            'total_project_days'     => 196.0,
            'flooring_start_percent' => 0.85,
            'unit_multiplier_rate'   => 0.25,
            'max_total_multiplier'   => 5.0,
            'calling_cooldown_hours' => 48.0,
        ]);

        $stored = CpeSetting::query()
            ->whereIn('key', array_keys($defaults))
            ->pluck('value', 'key')
            ->map(fn (mixed $value): float => (float) $value)
            ->all();

        return array_merge($defaults, $stored);
    }

    /**
     * @return array{stage_key: string, label: string, sequence: int, start_percent: float, end_percent: float}
     */
    private function resolveStage(mixed $stageKey): array
    {
        if (! filled($stageKey)) {
            throw new InvalidArgumentException('A construction stage is required to calculate CPE.');
        }

        $stage = CpeStage::query()
            ->where('stage_key', (string) $stageKey)
            ->where('active', true)
            ->first();

        if (! $stage) {
            throw new InvalidArgumentException("Unknown or inactive CPE stage [{$stageKey}].");
        }

        return [
            'stage_key'     => $stage->stage_key,
            'label'         => $stage->label,
            'sequence'      => (int) $stage->sequence,
            'start_percent' => (float) $stage->start_percent,
            'end_percent'   => (float) $stage->end_percent,
        ];
    }

    private function resolveCompletion(mixed $completion): int
    {
        if ($completion === null || $completion === '') {
            return 0;
        }

        $value = (int) $completion;

        if ($value < 0 || $value > 100) {
            throw new InvalidArgumentException('Stage completion must be between 0 and 100.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    private function multiplierBreakdown(array $input): array
    {
        return CpeMultiplierCategory::query()
            ->where('active', true)
            ->with(['options' => fn ($query) => $query->where('active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(function (CpeMultiplierCategory $category) use ($input): array {
                $rawValue = $input[$category->input_field] ?? null;
                $selectedKeys = is_array($rawValue)
                    ? array_values(array_filter(array_map('strval', $rawValue), static fn (string $v): bool => filled($v)))
                    : (filled($rawValue) ? [(string) $rawValue] : []);

                $selectedOptions = $category->options->whereIn('option_key', $selectedKeys)->values();
                $multiplier = $selectedOptions->max(fn ($option) => (float) $option->multiplier) ?? 1.0;

                return [
                    'category_key'    => $category->category_key,
                    'label'           => $category->label,
                    'input_field'     => $category->input_field,
                    'selected_keys'   => $selectedKeys,
                    'selected_labels' => $selectedOptions->pluck('label')->values()->all(),
                    'multiplier'      => round((float) $multiplier, 4),
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function unitMultiplierBreakdown(array $input, float $unitRate): array
    {
        $units = max(1, (int) ($input['number_of_units'] ?? 1));
        $multiplier = 1.0 + (($units - 1) * $unitRate);

        return [
            'category_key'    => 'number_of_units',
            'label'           => 'Number of Units',
            'input_field'     => 'number_of_units',
            'selected_keys'   => [$units],
            'selected_labels' => [$units.' unit'.($units === 1 ? '' : 's')],
            'multiplier'      => round($multiplier, 4),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function inputSnapshot(array $input, int $resolvedCompletion): array
    {
        $snapshot = collect($input)
            ->only([
                'current_stage',
                'current_stage_completion',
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
            ])
            ->all();

        $snapshot['current_stage_completion'] = $resolvedCompletion;

        return $snapshot;
    }
}
