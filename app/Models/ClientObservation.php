<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientObservation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_at'                => 'datetime',
            'predicted_stage_completion' => 'integer',
            'observed_stage_completion'  => 'integer',
            'days_since_anchor'          => 'integer',
            'input_snapshot'             => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function predictionRuns(): HasMany
    {
        return $this->hasMany(CpePredictionRun::class, 'observation_id');
    }
}
