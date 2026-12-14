<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientObservation;
use App\Models\User;
use App\Services\Cpe\CpeSyncService;
use Illuminate\Support\Carbon;

class ClientTransferService
{
    public function __construct(private readonly CpeSyncService $cpeSyncService)
    {
    }

    /**
     * Central bucket transition boundary across the entire unified app.
     *
     * @param  array<string, mixed>  $clientUpdates
     */
    public function transfer(
        Client $client,
        string $toBucket,
        ?User $user = null,
        string $source = 'manual',
        ?string $reason = null,
        ?ClientObservation $observation = null,
        ?int $waitMonths = null,
        array $clientUpdates = [],
    ): Client {
        $fromBucket = $client->bucket;
        $updates = array_merge($clientUpdates, ['bucket' => $toBucket]);

        // Start a fresh calling cycle when re-entering Calling System (historical client_calls remain intact).
        if ($toBucket === 'calling_system' && $fromBucket !== 'calling_system') {
            $updates['call_count'] ??= 0;
            $updates['missed_call_count'] ??= 0;
            $updates['last_called_at'] ??= null;
            $updates['calling_cycle_started_at'] ??= now();
        }

        // Wait for Development: simple follow-up date X months from now.
        if ($toBucket === 'wait_for_development') {
            if ($waitMonths !== null && $waitMonths > 0) {
                $waitDate = Carbon::now()->addMonths($waitMonths)->toDateString();
                $updates['wait_until_date'] = $waitDate;
                $updates['due_date'] ??= $waitDate;
            }
        } else {
            $updates['wait_until_date'] = null;
        }

        // Terminal buckets clear schedule triggers and preserve previous_bucket for trash restore.
        if ($toBucket === 'trashed') {
            $updates['previous_bucket'] = $fromBucket !== 'trashed' ? $fromBucket : $client->previous_bucket;
            $updates['due_date'] = null;
            $updates['due_stage_trigger'] = null;
        } elseif ($toBucket === 'completed') {
            $updates['due_date'] = null;
            $updates['due_stage_trigger'] = null;
        }

        $client->forceFill($updates)->save();

        if ($fromBucket !== $toBucket) {
            $client->transfers()->create([
                'user_id'        => $user?->id,
                'from_bucket'    => $fromBucket,
                'to_bucket'      => $toBucket,
                'source'         => $source,
                'reason'         => filled($reason) ? trim($reason) : null,
                'transferred_at' => now(),
            ]);
        }

        $this->cpeSyncService->syncClient(
            client: $client->fresh(),
            user: $user,
            source: $source,
            observation: $observation,
        );

        if ($toBucket === 'trashed' && ! $client->trashed()) {
            $client->delete();
        }

        return $client->fresh();
    }
}
