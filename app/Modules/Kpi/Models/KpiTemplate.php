<?php

namespace App\Modules\Kpi\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template indikator KPI. Dipensiunkan lewat status; tidak dihapus. */
class KpiTemplate extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    public const STATUSES = ['draft', 'active', 'retired'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['retired_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(KpiTemplateVersion::class, 'template_id')->orderBy('version');
    }

    public function draft(): ?KpiTemplateVersion
    {
        return $this->versions()->where('status', 'draft')->first();
    }

    /** Versi aktif terbaru: yang dipakai penetapan target baru. */
    public function activeVersion(): ?KpiTemplateVersion
    {
        return KpiTemplateVersion::query()->where('template_id', $this->id)->where('status', 'active')->orderByDesc('version')->first();
    }
}
