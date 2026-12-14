<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientTask extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'subtasks'     => 'array',
            'due_date'     => 'date',
            'completed_at' => 'datetime',
            'sort_order'   => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
