<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientContact extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function phone(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => PhoneNumber::format($value),
            set: fn (?string $value) => PhoneNumber::format($value),
        );
    }

    public function getDisplayRoleAttribute(): string
    {
        if ($this->role === 'other' && filled($this->role_label)) {
            return (string) $this->role_label;
        }

        return config("cct.contact_roles.{$this->role}", ucfirst((string) $this->role));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
