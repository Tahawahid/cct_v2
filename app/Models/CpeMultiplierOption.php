<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CpeMultiplierOption extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'multiplier' => 'decimal:3',
            'sort_order' => 'integer',
            'active'     => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CpeMultiplierCategory::class, 'category_id');
    }
}
