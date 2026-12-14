<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CpeSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
        ];
    }
}
