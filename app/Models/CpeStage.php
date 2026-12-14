<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CpeStage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sequence'      => 'integer',
            'start_percent' => 'decimal:4',
            'end_percent'   => 'decimal:4',
            'active'        => 'boolean',
        ];
    }
}
