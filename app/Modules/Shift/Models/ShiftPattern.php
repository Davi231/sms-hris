<?php

namespace App\Modules\Shift\Models;

use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** SHF-005 pola rotasi: siklus N hari. Penerapannya menulis jadwal per orang, jadi mengubah pola tidak mengubah jadwal yang sudah dibuat. */
class ShiftPattern extends Model implements ScopedResource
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

    public function days(): HasMany
    {
        return $this->hasMany(ShiftPatternDay::class, 'pattern_id')->orderBy('position');
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;

        return ['site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [$region] : []];
    }
}
