<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientSample extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'sent_date'      => 'date',
            'approved_date'  => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
