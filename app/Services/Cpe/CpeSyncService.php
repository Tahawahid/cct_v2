<?php

namespace App\Services\Cpe;

use App\Models\Client;
use App\Models\ClientObservation;
use App\Models\CpePredictionRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CpeSyncService
{
    public function __construct(
        private readonly CpeCalculator $calculator,
        private readonly CpeProgressionService $progressionService,
    ) {
    }

    /**
     * Synchronize CPE state for a single client according to bucket rules:
     * - current_clients, calling_system, visit_in_person -> active CPE sync
     * - entries, wait_for_development, future, completed, trashed -> not_required
     */
    public function syncClient(
        Client $client,
        ?User $user = null,
        string $source = 'cpe_sync',
        ?ClientObservation $observation = null,
        ?Carbon $asOf = null,
    ): string {
        $client = $client->fresh();

        if (! $client->isCpeSyncedBucket()) {
            $client->forceFill([
                'cpe_sync_status'    => 'not_required',
                'cpe_last_synced_at' => null,
            ])->save();

            return 'not_required';
        }

        if (! filled($client->current_stage)) {
            $client->forceFill([
                'cpe_sync_status'    => 'incomplete',
                'cpe_last_synced_at' => null,
            ])->save();

            return 'incomplete';
        }

        $now = $asOf ?? now();
        $this->progressionService->applyAutoProgression($client, $now);
        $client = $client->fresh();

        try {
            $result = $this->calculator->calculate($client->toCpeInput(), $now);
        } catch (InvalidArgumentException) {
            $client->forceFill([
                'cpe_sync_status'    => 'incomplete',
                'cpe_last_synced_at' => null,
            ])->save();

            return 'incomplete';
        }

        CpePredictionRun::query()->create([
            'client_id'               => $client->id,
            'observation_id'          => $observation?->id,
            'user_id'                 => $user?->id,
            'source'                  => $source,
            'input_snapshot'          => $result['input_snapshot'],
            'settings_snapshot'       => $result['settings_snapshot'],
            'multiplier_breakdown'    => $result['multiplier_breakdown'],
            'total_multiplier'        => $result['total_multiplier'],
            'current_overall_percent' => $result['current_overall_percent'],
            'projected_days'          => $result['projected_days'],
            'total_scaled_days'       => $result['total_scaled_days'],
            'projected_flooring_date' => $result['projected_flooring_date'],
            'timeline'                => $result['timeline'],
        ]);

        $client->forceFill([
            'cpe_sync_status'         => 'synced',
            'cpe_last_synced_at'      => $now,
            'cpe_overall_percent'     => $result['current_overall_percent'],
            'projected_flooring_date' => $result['projected_flooring_date'],
            'cpe_timeline'            => $result['timeline'],
        ])->save();

        return 'synced';
    }

    /**
     * @return array{total: int, synced: int, incomplete: int}
     */
    public function syncAll(string $source = 'scheduled_sync', ?Carbon $asOf = null): array
    {
        $stats = ['total' => 0, 'synced' => 0, 'incomplete' => 0];
        $buckets = config('cct.cpe_sync_buckets', []);

        Client::query()
            ->whereIn('bucket', $buckets)
            ->orderBy('id')
            ->chunkById(100, function ($clients) use (&$stats, $source, $asOf): void {
                foreach ($clients as $client) {
                    $status = $this->syncClient($client, source: $source, asOf: $asOf);
                    $stats['total']++;

                    if ($status === 'synced') {
                        $stats['synced']++;
                    } elseif ($status === 'incomplete') {
                        $stats['incomplete']++;
                    }
                }
            });

        return $stats;
    }
}
