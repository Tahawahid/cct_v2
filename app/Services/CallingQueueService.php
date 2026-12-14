<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CallingQueueService
{
    public const MAX_MISSED_CALLS_BEFORE_VISIT = 5;

    public function cooldownHours(): float
    {
        $stored = CpeSetting::query()->where('key', 'calling_cooldown_hours')->value('value');

        return $stored !== null
            ? max(0.0, (float) $stored)
            : (float) config('cct.cpe.defaults.calling_cooldown_hours', 48.0);
    }

    /**
     * Classify a calling lead into one of: 'ready', 'cooldown', 'scheduled'.
     */
    public function laneFor(Client $client, ?Carbon $now = null, ?float $cooldownHours = null): string
    {
        $now = $now ?? now();
        $cooldownHours = $cooldownHours ?? $this->cooldownHours();
        $today = $now->copy()->startOfDay();

        // Explicit overdue or due-today callback ALWAYS surfaces in Ready
        if ($client->due_date !== null) {
            $dueDay = $client->due_date->copy()->startOfDay();
            if ($dueDay->lte($today)) {
                return 'ready';
            }

            return 'scheduled';
        }

        // Check cooldown window since last call in current cycle
        if ($client->last_called_at !== null && $cooldownHours > 0) {
            $cooldownEndsAt = $client->last_called_at->copy()->addMinutes((int) round($cooldownHours * 60));
            if ($cooldownEndsAt->gt($now)) {
                return 'cooldown';
            }
        }

        return 'ready';
    }

    public function cooldownEndsAt(Client $client, ?float $cooldownHours = null): ?Carbon
    {
        $cooldownHours = $cooldownHours ?? $this->cooldownHours();

        if ($client->last_called_at === null || $cooldownHours <= 0) {
            return null;
        }

        return $client->last_called_at->copy()->addMinutes((int) round($cooldownHours * 60));
    }

    /**
     * Build lanes, stats, and prioritized calling queue.
     *
     * @return array{
     *     stats: array{ready: int, due_now: int, cooldown: int, scheduled: int, total: int},
     *     lanes: array{ready: Collection<int, Client>, cooldown: Collection<int, Client>, scheduled: Collection<int, Client>, all: Collection<int, Client>},
     *     cooldown_hours: float
     * }
     */
    public function build(string $search = '', ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $today = $now->copy()->startOfDay();
        $cooldownHours = $this->cooldownHours();
        $stageSeq = CpeStage::query()->pluck('sequence', 'stage_key');

        $baseQuery = Client::query()
            ->where('bucket', 'calling_system')
            ->with(['contacts'])
            ->select([
                'id', 'name', 'site_address', 'due_date', 'due_stage_trigger',
                'current_stage', 'current_stage_completion', 'projected_flooring_date',
                'call_count', 'missed_call_count', 'call_urgency', 'last_called_at',
                'calling_cycle_started_at', 'created_at',
            ]);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $baseQuery->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('site_address', 'like', $like)
                    ->orWhereHas('contacts', function ($c) use ($like) {
                        $c->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $all = $baseQuery->get();

        $ready = collect();
        $cooldown = collect();
        $scheduled = collect();
        $dueNowCount = 0;

        foreach ($all as $client) {
            $lane = $this->laneFor($client, $now, $cooldownHours);
            $client->setAttribute('calling_lane', $lane);
            $client->setAttribute('cooldown_ends_at', $this->cooldownEndsAt($client, $cooldownHours));

            if ($client->due_date !== null && $client->due_date->copy()->startOfDay()->lte($today)) {
                $dueNowCount++;
            }

            if ($lane === 'ready') {
                $ready->push($client);
            } elseif ($lane === 'cooldown') {
                $cooldown->push($client);
            } else {
                $scheduled->push($client);
            }
        }

        // Priority ordering for Ready queue:
        // 1. Due today/overdue first
        // 2. Later construction stage (closer to flooring) first
        // 3. Higher stage completion
        // 4. Higher urgency (1-10)
        // 5. Fewer calls attempted in cycle
        // 6. Earlier due date / ID
        $sortedReady = $ready->sort(function (Client $a, Client $b) use ($today, $stageSeq): int {
            $aDue = $a->due_date !== null && $a->due_date->copy()->startOfDay()->lte($today) ? 0 : 1;
            $bDue = $b->due_date !== null && $b->due_date->copy()->startOfDay()->lte($today) ? 0 : 1;
            if ($aDue !== $bDue) {
                return $aDue <=> $bDue;
            }

            $aStage = (int) ($stageSeq[$a->current_stage] ?? 0);
            $bStage = (int) ($stageSeq[$b->current_stage] ?? 0);
            if ($aStage !== $bStage) {
                return $bStage <=> $aStage;
            }

            $aComp = (int) ($a->current_stage_completion ?? 0);
            $bComp = (int) ($b->current_stage_completion ?? 0);
            if ($aComp !== $bComp) {
                return $bComp <=> $aComp;
            }

            $aUrg = (int) ($a->call_urgency ?? 0);
            $bUrg = (int) ($b->call_urgency ?? 0);
            if ($aUrg !== $bUrg) {
                return $bUrg <=> $aUrg;
            }

            if ((int) $a->call_count !== (int) $b->call_count) {
                return (int) $a->call_count <=> (int) $b->call_count;
            }

            return $a->id <=> $b->id;
        })->values();

        $sortedCooldown = $cooldown->sortBy(fn (Client $c) => $c->last_called_at?->timestamp ?? 0)->values();
        $sortedScheduled = $scheduled->sortBy(fn (Client $c) => [$c->due_date?->toDateString() ?? '9999-12-31', $c->id])->values();
        $sortedAll = $sortedReady->concat($sortedScheduled)->concat($sortedCooldown)->values();

        return [
            'stats' => [
                'ready'     => $sortedReady->count(),
                'due_now'   => $dueNowCount,
                'cooldown'  => $sortedCooldown->count(),
                'scheduled' => $sortedScheduled->count(),
                'total'     => $all->count(),
            ],
            'lanes' => [
                'ready'     => $sortedReady,
                'cooldown'  => $sortedCooldown,
                'scheduled' => $sortedScheduled,
                'all'       => $sortedAll,
            ],
            'cooldown_hours' => $cooldownHours,
        ];
    }
}
