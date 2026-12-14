<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CpeMultiplierCategory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'active'     => 'boolean',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(CpeMultiplierOption::class, 'category_id')->orderBy('sort_order');
    }
}
