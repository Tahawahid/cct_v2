<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntryImportRow extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'row_number'      => 'integer',
            'raw_data'        => 'array',
            'normalized_data' => 'array',
            'processed_at'    => 'datetime',
            'skipped_at'      => 'datetime',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(EntryImport::class, 'entry_import_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function getDisplayTitleAttribute(): string
    {
        $data = $this->normalized_data ?? [];

        return (string) ($data['name']
            ?? $data['site_address']
            ?? ($data['contacts'][0]['name'] ?? null)
            ?? "Row #{$this->row_number}");
    }
}
