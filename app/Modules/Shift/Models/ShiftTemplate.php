<?php

namespace App\Modules\Shift\Models;

use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** SHF-001. Kode tetap; jam hidup di versi. site null = semua site (hanya scope company yang mengelola). Tidak dihapus. */
class ShiftTemplate extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['site_id' => 'integer', 'deactivated_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ShiftTemplateVersion::class, 'template_id')->orderByDesc('version');
    }

    /** Versi yang berlaku pada tanggal kerja; null bila belum berlaku. */
    public function versionOn(string $date): ?ShiftTemplateVersion
    {
        return $this->versions()->whereDate('effective_from', '<=', $date)->reorder()->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;

        return ['site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [$region] : []];
    }
}
