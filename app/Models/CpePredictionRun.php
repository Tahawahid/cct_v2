<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CpePredictionRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'input_snapshot'          => 'array',
            'settings_snapshot'       => 'array',
            'multiplier_breakdown'    => 'array',
            'total_multiplier'        => 'decimal:4',
            'current_overall_percent' => 'decimal:4',
            'projected_days'          => 'integer',
            'total_scaled_days'       => 'integer',
            'projected_flooring_date' => 'date',
            'timeline'                => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(ClientObservation::class, 'observation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
