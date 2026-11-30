<?php

namespace App\Modules\Shift\Models;

use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** SHF-005 tanggal pengecualian (libur). site null = semua site. TODO-DEC-02: daftar libur diisi pengguna; tidak ada data bawaan. */
class ShiftCalendarException extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['site_id' => 'integer', 'date' => 'date', 'deactivated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->active_key = ($row->status ?? 'active') === 'active' ? ($row->site_id ?? 0).':'.$row->date->toDateString() : null;
        });
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;

        return ['site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [$region] : []];
    }
}
