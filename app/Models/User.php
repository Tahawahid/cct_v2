<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_admin',
        'is_hidden',
        'module_access',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Legacy v1 module_access aliases mapped to v2 canonical module keys.
     *
     * @var array<string, list<string>>
     */
    public const MODULE_ALIASES = [
        'dashboard'            => ['dashboard', 'quick_view'],
        'entries'              => ['entries', 'route_entry', 'clients'],
        'sales_manager'        => ['sales_manager', 'current_clients'],
        'calling_system'       => ['calling_system'],
        'visit_in_person'      => ['visit_in_person'],
        'wait_for_development' => ['wait_for_development'],
        'future_clients'       => ['future_clients', 'future', 'future_jobs'],
        'trashed'              => ['trashed'],
        'cpe_settings'         => ['cpe_settings', 'cpe'],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_admin'          => 'boolean',
            'is_hidden'         => 'boolean',
            'module_access'     => 'array',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_hidden', false);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function canAccessModule(string $module): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $granted = is_array($this->module_access) ? $this->module_access : [];
        if ($granted === []) {
            return false;
        }

        $acceptedKeys = self::MODULE_ALIASES[$module] ?? [$module];

        foreach ($acceptedKeys as $key) {
            if (in_array($key, $granted, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalized canonical module keys this user can access.
     *
     * @return list<string>
     */
    public function accessibleModules(): array
    {
        $all = array_keys(config('cct.modules', []));
        if ($this->isAdmin()) {
            return $all;
        }

        return array_values(array_filter($all, fn (string $m) => $this->canAccessModule($m)));
    }

    public function firstAccessibleUrl(): string
    {
        $ordered = [
            'dashboard'            => fn () => route('home'),
            'sales_manager'        => fn () => route('sales-manager.index'),
            'calling_system'       => fn () => route('calling-system.index'),
            'entries'              => fn () => route('entries.index'),
            'visit_in_person'      => fn () => route('sections.index', ['section' => 'visit-in-person']),
            'wait_for_development' => fn () => route('sections.index', ['section' => 'wait-for-development']),
            'future_clients'       => fn () => route('sections.index', ['section' => 'future']),
            'trashed'              => fn () => route('sections.index', ['section' => 'trashed']),
            'cpe_settings'         => fn () => route('cpe.index'),
        ];

        foreach ($ordered as $module => $urlFactory) {
            if ($this->canAccessModule($module)) {
                return $urlFactory();
            }
        }

        return route('login');
    }

    public function getDisplayNameAttribute(): string
    {
        return trim((string) ($this->name ?: $this->username ?: $this->email ?: 'User #'.$this->id));
    }

    public function assignedClients(): HasMany
    {
        return $this->hasMany(Client::class, 'assigned_user_id');
    }
}
