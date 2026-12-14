<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EntryImport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total_rows'     => 'integer',
            'processed_rows' => 'integer',
            'skipped_rows'   => 'integer',
            'completed_at'   => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(EntryImportRow::class)->orderBy('row_number');
    }

    public function pendingRows(): HasMany
    {
        return $this->hasMany(EntryImportRow::class)->where('status', 'pending')->orderBy('row_number');
    }

    public function getPendingCountAttribute(): int
    {
        return max(0, $this->total_rows - $this->processed_rows - $this->skipped_rows);
    }

    public function recalculateCounts(): self
    {
        $total = $this->rows()->count();
        $processed = $this->rows()->where('status', 'processed')->count();
        $skipped = $this->rows()->where('status', 'skipped')->count();
        $pending = max(0, $total - $processed - $skipped);

        $this->forceFill([
            'total_rows'     => $total,
            'processed_rows' => $processed,
            'skipped_rows'   => $skipped,
            'status'         => $pending === 0 && $total > 0 ? 'completed' : 'active',
            'completed_at'   => $pending === 0 && $total > 0 ? ($this->completed_at ?? now()) : null,
        ])->save();

        return $this->fresh();
    }
}
