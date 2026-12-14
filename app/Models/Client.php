<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $attributes = [
        'bucket'            => 'entries',
        'number_of_units'   => 1,
        'cpe_sync_status'   => 'not_required',
        'sales_stage'       => 'met_owner',
        'call_count'        => 0,
        'missed_call_count' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $client): void {
            $client->site_address_fingerprint = self::addressFingerprint($client->site_address);
        });

        static::deleting(function (self $client): void {
            if (! $client->isForceDeleting()) {
                return;
            }

            foreach ($client->files()->get() as $file) {
                Storage::disk('public')->delete($file->path);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'number_of_units'                => 'integer',
            'current_stage_completion'       => 'integer',
            'visible_bottlenecks'            => 'array',
            'cpe_overall_percent'            => 'decimal:4',
            'cpe_progression_anchor_at'      => 'datetime',
            'cpe_progression_anchor_overall' => 'decimal:4',
            'cpe_project_start_date'         => 'date',
            'cpe_last_synced_at'             => 'datetime',
            'cpe_auto_progressed_at'         => 'datetime',
            'cpe_timeline'                   => 'array',
            'projected_flooring_date'        => 'date',
            'assigned_flooring_date'         => 'date',
            'due_date'                       => 'date',
            'wait_until_date'                => 'date',
            'last_observed_at'               => 'datetime',
            'met_with_owner'                 => 'boolean',
            'project_value'                  => 'decimal:2',
            'sales_stage_notes'              => 'array',
            'call_count'                     => 'integer',
            'missed_call_count'              => 'integer',
            'call_urgency'                   => 'integer',
            'last_called_at'                 => 'datetime',
            'calling_cycle_started_at'       => 'datetime',
        ];
    }

    /**
     * Primary headline title across the entire app: Client / Project Name first,
     * falling back gracefully if left blank since all fields are optional.
     */
    public function getDisplayNameAttribute(): string
    {
        if (filled($this->name)) {
            return (string) $this->name;
        }

        if (filled($this->site_address)) {
            return (string) $this->site_address;
        }

        $primaryContact = $this->relationLoaded('contacts')
            ? $this->contacts->firstWhere('is_primary', true) ?? $this->contacts->first()
            : $this->contacts()->orderByDesc('is_primary')->orderBy('sort_order')->first();

        if ($primaryContact && filled($primaryContact->name)) {
            return (string) $primaryContact->name;
        }

        return 'Unnamed Project #'.($this->id ?? 'New');
    }

    public static function addressFingerprint(?string $address): ?string
    {
        $normalized = Str::of((string) $address)
            ->trim()
            ->lower()
            ->replaceMatches('/\s+/', ' ')
            ->value();

        return $normalized !== '' ? hash('sha256', $normalized) : null;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClientNote::class)->latest();
    }

    public function files(): HasMany
    {
        return $this->hasMany(ClientFile::class)->latest();
    }

    public function calls(): HasMany
    {
        return $this->hasMany(ClientCall::class)->latest('called_at');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(ClientObservation::class)->latest('observed_at');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(ClientTransfer::class)->latest('transferred_at');
    }

    public function cpePredictionRuns(): HasMany
    {
        return $this->hasMany(CpePredictionRun::class)->latest();
    }

    public function samples(): HasMany
    {
        return $this->hasMany(ClientSample::class)->latest();
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(ClientMeasurement::class)->latest();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ClientTask::class)->orderBy('sort_order')->orderBy('due_date');
    }

    public function attachedClients(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'client_links',
            'primary_client_id',
            'attached_client_id'
        )->withPivot(['id', 'notes', 'sort_order'])->withTimestamps();
    }

    public function parentClients(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'client_links',
            'attached_client_id',
            'primary_client_id'
        )->withPivot(['id', 'notes', 'sort_order'])->withTimestamps();
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isCpeSyncedBucket(): bool
    {
        return in_array($this->bucket, config('cct.cpe_sync_buckets', []), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toCpeInput(): array
    {
        return [
            'current_stage'            => $this->current_stage,
            'current_stage_completion' => $this->current_stage_completion,
            'work_activity_level'      => $this->work_activity_level,
            'materials_status'         => $this->materials_status,
            'builder_type'             => $this->builder_type,
            'visible_bottlenecks'      => $this->visible_bottlenecks ?? [],
            'stories'                  => $this->stories,
            'square_footage'           => $this->square_footage,
            'number_of_units'          => $this->number_of_units ?? 1,
            'lot_type'                 => $this->lot_type,
            'neighborhood_type'        => $this->neighborhood_type,
            'architectural_complexity' => $this->architectural_complexity,
        ];
    }
}
