<?php

namespace App\Services\Cpe;

use App\Models\Client;
use App\Models\ClientObservation;
use App\Models\CpeStage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CpeProgressionService
{
    private const CHECKPOINTS = [0, 25, 50, 75, 100];

    public function __construct(private readonly CpeCalculator $calculator)
    {
    }

    public function isEnabled(): bool
    {
        return (bool) config('cct.cpe.auto_progression_enabled', true);
    }

    public function isMinuteAsDayMode(): bool
    {
        return (bool) config('cct.cpe.test_minute_as_day', false)
            && ! app()->environment('production');
    }

    /**
     * Anchor a client's current stage & completion at the given timestamp so future
     * calendar days advance smoothly from this point.
     */
    public function captureAnchor(Client $client, ?Carbon $at = null): void
    {
        if (! $this->hasValidStage($client)) {
            return;
        }

        $completion = (int) ($client->current_stage_completion ?? 0);
        $overall = $this->overallPercentFromStage((string) $client->current_stage, $completion);
        $totalScaledDays = $this->totalScaledDaysForClient($client);

        $anchorAt = $at
            ? ($this->isMinuteAsDayMode() ? $at->copy() : $at->copy()->startOfDay())
            : ($this->isMinuteAsDayMode() ? now() : now()->startOfDay());

        $elapsedUnits = (int) round($overall * $totalScaledDays);
        $projectStart = $this->isMinuteAsDayMode()
            ? $anchorAt->copy()->subMinutes($elapsedUnits)
            : $anchorAt->copy()->subDays($elapsedUnits);

        $client->forceFill([
            'current_stage_completion'       => $completion,
            'cpe_overall_percent'            => round($overall, 4),
            'cpe_progression_anchor_at'      => $anchorAt,
            'cpe_progression_anchor_overall' => round($overall, 4),
            'cpe_project_start_date'         => $projectStart->toDateString(),
        ])->save();
    }

    /**
     * Advance stage/completion based on elapsed time since anchor.
     * Also activates due_date when due_stage_trigger is reached.
     */
    public function applyAutoProgression(Client $client, ?Carbon $now = null): bool
    {
        if (! $this->isEnabled() || ! $this->canProgress($client)) {
            return false;
        }

        $now = $now ?? now();
        $client = $client->fresh();

        if (! $client->cpe_progression_anchor_at || $client->cpe_progression_anchor_overall === null) {
            $this->captureAnchor($client, $now);
            $client = $client->fresh();
        }

        $totalScaledDays = $this->totalScaledDaysForClient($client);
        $elapsedUnits = $this->elapsedUnitsSinceAnchor($client, $now);
        $anchorOverall = (float) $client->cpe_progression_anchor_overall;

        $todayOverall = min(1.0, max($anchorOverall, $anchorOverall + ($elapsedUnits / max(1, $totalScaledDays))));

        [$newStageKey, $newCompletion] = $this->stageAndCompletionFromOverall($todayOverall);

        $updates = [
            'cpe_overall_percent' => round($todayOverall, 4),
        ];

        $stageChanged = $newStageKey !== $client->current_stage
            || (int) $client->current_stage_completion !== $newCompletion;

        if ($stageChanged) {
            $updates['current_stage'] = $newStageKey;
            $updates['current_stage_completion'] = $newCompletion;
            $updates['cpe_auto_progressed_at'] = $now;
        }

        // If client is waiting on a construction stage trigger, surface them when reached.
        if (filled($client->due_stage_trigger) && $this->hasReachedStage($newStageKey, (string) $client->due_stage_trigger)) {
            $updates['due_date'] = $now->toDateString();
            $updates['due_stage_trigger'] = null;
        }

        $client->forceFill($updates)->save();

        return $stageChanged;
    }

    /**
     * Record a field stage override/correction on mobile/web:
     * logs (predicted vs. actual, elapsed days, input snapshot) for future ML calibration,
     * updates the client's stage, and re-anchors progression from today.
     */
    public function recordFieldCorrection(
        Client $client,
        string $actualStageKey,
        int $actualCompletion = 0,
        ?User $user = null,
        ?string $notes = null,
        ?Carbon $observedAt = null,
    ): ClientObservation {
        $observedAt = $observedAt ?? now();
        $daysSinceAnchor = $client->cpe_progression_anchor_at
            ? (int) Carbon::parse($client->cpe_progression_anchor_at)->startOfDay()->diffInDays($observedAt->copy()->startOfDay())
            : null;

        $observation = $client->observations()->create([
            'user_id'                    => $user?->id,
            'source'                     => 'stage_correction',
            'observed_at'                => $observedAt,
            'predicted_stage'            => $client->current_stage,
            'predicted_stage_completion' => $client->current_stage_completion,
            'observed_stage'             => $actualStageKey,
            'observed_stage_completion'  => $actualCompletion,
            'days_since_anchor'          => $daysSinceAnchor,
            'input_snapshot'             => $client->toCpeInput(),
            'notes'                      => $notes,
        ]);

        $client->forceFill([
            'current_stage'            => $actualStageKey,
            'current_stage_completion' => $actualCompletion,
            'last_observed_at'         => $observedAt,
        ])->save();

        $this->captureAnchor($client->fresh(), $observedAt);

        return $observation;
    }

    public function overallPercentFromStage(string $stageKey, int $completion): float
    {
        $stage = $this->activeStages()->firstWhere('stage_key', $stageKey);

        if (! $stage) {
            throw new InvalidArgumentException("Unknown CPE stage [{$stageKey}].");
        }

        $completion = max(0, min(100, $completion));
        $start = (float) $stage->start_percent;
        $end = (float) $stage->end_percent;

        return $start + (($completion / 100) * ($end - $start));
    }

    /**
     * @return array{0: string, 1: int}
     */
    public function stageAndCompletionFromOverall(float $overall): array
    {
        $overall = max(0.0, min(1.0, $overall));
        $stages = $this->activeStages();

        // Walk in sequence; pick the first active stage containing this overall percentage.
        foreach ($stages as $stage) {
            $start = (float) $stage->start_percent;
            $end = (float) $stage->end_percent;

            if ($overall < $start - 0.000001 || $overall > $end + 0.000001) {
                continue;
            }

            $span = max(0.0001, $end - $start);
            $rawCompletion = (($overall - $start) / $span) * 100;

            return [$stage->stage_key, $this->snapCheckpoint($rawCompletion)];
        }

        $first = $stages->first();
        $last = $stages->last();

        if ($first && $overall < (float) $first->start_percent) {
            return [$first->stage_key, 0];
        }

        return [$last->stage_key, 100];
    }

    public function hasReachedStage(string $currentStageKey, string $targetStageKey): bool
    {
        $stages = $this->activeStages()->keyBy('stage_key');
        $current = $stages->get($currentStageKey);
        $target = $stages->get($targetStageKey);

        if (! $current || ! $target) {
            return false;
        }

        return (int) $current->sequence >= (int) $target->sequence;
    }

    private function canProgress(Client $client): bool
    {
        return $this->hasValidStage($client) && $client->isCpeSyncedBucket();
    }

    private function hasValidStage(Client $client): bool
    {
        if (! filled($client->current_stage)) {
            return false;
        }

        return CpeStage::query()
            ->where('stage_key', $client->current_stage)
            ->where('active', true)
            ->exists();
    }

    private function totalScaledDaysForClient(Client $client): int
    {
        $calc = $this->calculator->calculate($client->toCpeInput());

        return max(1, (int) $calc['total_scaled_days']);
    }

    private function elapsedUnitsSinceAnchor(Client $client, Carbon $now): int
    {
        $anchorAt = Carbon::parse($client->cpe_progression_anchor_at);

        if ($this->isMinuteAsDayMode()) {
            return max(0, (int) $anchorAt->diffInMinutes($now, false));
        }

        return max(0, (int) $anchorAt->copy()->startOfDay()->diffInDays($now->copy()->startOfDay(), false));
    }

    private function snapCheckpoint(float $rawCompletion): int
    {
        $closest = self::CHECKPOINTS[0];
        $smallestDelta = abs($rawCompletion - $closest);

        foreach (self::CHECKPOINTS as $checkpoint) {
            $delta = abs($rawCompletion - $checkpoint);
            if ($delta < $smallestDelta) {
                $smallestDelta = $delta;
                $closest = $checkpoint;
            }
        }

        return $closest;
    }

    /**
     * @return Collection<int, CpeStage>
     */
    private function activeStages(): Collection
    {
        return CpeStage::query()
            ->where('active', true)
            ->orderBy('sequence')
            ->get();
    }
}
