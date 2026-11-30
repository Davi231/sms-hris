<?php

namespace App\Modules\Asset\Models;

use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Aset (unit bernomor) atau barang habis pakai (stok). Tidak dihapus; dipensiunkan lewat status. */
class Asset extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    public const KINDS = ['unit', 'consumable'];

    public const STATUSES = ['available', 'assigned', 'repair', 'lost', 'retired'];

    protected $table = 'ast_assets';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['site_id' => 'integer', 'stock' => 'integer'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(Handover::class, 'asset_id')->orderByDesc('id');
    }

    public function isUnit(): bool
    {
        return $this->kind === 'unit';
    }

    public function scopeAttributes(): array
    {
        return $this->site_id ? ['site' => [$this->site_id], 'region' => array_values(array_filter([(int) $this->site?->region_id]))] : [];
    }
}
