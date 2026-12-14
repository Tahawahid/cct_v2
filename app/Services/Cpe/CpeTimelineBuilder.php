<?php

namespace App\Services\Cpe;

use App\Models\CpeStage;
use Illuminate\Support\Carbon;

class CpeTimelineBuilder
{
    private const CHECKPOINTS = [0, 25, 50, 75, 100];

    /**
     * @return array{
     *     generated_at: string,
     *     project_start_date: string,
     *     project_end_date: string,
     *     total_scaled_days: int,
     *     current_overall_percent: float,
     *     current_stage_key: string,
     *     current_stage_completion: int,
     *     stages: array<int, array<string, mixed>>
     * }
     */
    public function build(
        float $currentOverallPercent,
        int $totalScaledDays,
        Carbon $asOf,
        string $currentStageKey,
        int $currentStageCompletion,
    ): array {
        $asOf = $asOf->copy()->startOfDay();
        $currentOverallPercent = max(0.0, min(1.0, $currentOverallPercent));
        $totalScaledDays = max(1, $totalScaledDays);

        $daysAtCurrent = (int) round($currentOverallPercent * $totalScaledDays);
        $projectStart = $asOf->copy()->subDays($daysAtCurrent);
        $projectEnd = $projectStart->copy()->addDays($totalScaledDays);

        $stages = [];
        $activeStages = CpeStage::query()
            ->where('active', true)
            ->orderBy('sequence')
            ->get();

        foreach ($activeStages as $stage) {
            $stageKey = $stage->stage_key;
            $startPercent = (float) $stage->start_percent;
            $endPercent = (float) $stage->end_percent;
            $checkpoints = [];

            foreach (self::CHECKPOINTS as $checkpoint) {
                $overall = $startPercent + (($checkpoint / 100) * ($endPercent - $startPercent));
                $daysFromStart = (int) round($overall * $totalScaledDays);
                $projectedDate = $projectStart->copy()->addDays($daysFromStart)->toDateString();

                $checkpoints[] = [
                    'checkpoint'      => $checkpoint,
                    'overall_percent' => round($overall * 100, 1),
                    'note'            => config("cpe_checkpoints.{$stageKey}.{$checkpoint}", "{$checkpoint}% complete"),
                    'projected_date'  => $projectedDate,
                    'status'          => $this->checkpointStatus(
                        $stageKey,
                        $checkpoint,
                        $overall,
                        $currentOverallPercent,
                        $currentStageKey,
                        $currentStageCompletion,
                    ),
                ];
            }

            $stages[] = [
                'stage_key'     => $stageKey,
                'stage_label'   => $stage->label,
                'sequence'      => (int) $stage->sequence,
                'start_percent' => round($startPercent * 100, 1),
                'end_percent'   => round($endPercent * 100, 1),
                'checkpoints'   => $checkpoints,
            ];
        }

        return [
            'generated_at'             => now()->toIso8601String(),
            'project_start_date'       => $projectStart->toDateString(),
            'project_end_date'         => $projectEnd->toDateString(),
            'total_scaled_days'        => $totalScaledDays,
            'current_overall_percent'  => round($currentOverallPercent * 100, 1),
            'current_stage_key'        => $currentStageKey,
            'current_stage_completion' => $currentStageCompletion,
            'stages'                   => $stages,
        ];
    }

    private function checkpointStatus(
        string $stageKey,
        int $checkpoint,
        float $overall,
        float $currentOverall,
        string $currentStageKey,
        int $currentCompletion,
    ): string {
        if ($overall < $currentOverall - 0.0001) {
            return 'completed';
        }

        if ($stageKey === $currentStageKey && ($checkpoint === $currentCompletion || abs($overall - $currentOverall) < 0.0001)) {
            return 'current';
        }

        if ($overall > $currentOverall + 0.0001) {
            return 'upcoming';
        }

        return 'completed';
    }
}
