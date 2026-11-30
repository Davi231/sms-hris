<?php

namespace App\Modules\Site\Models;

use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu versi kebijakan lokasi site. Versi yang sudah berlaku tidak diubah (kecuali akhir periodenya); transaksi memakai versi pada tanggal kejadian. */
class SiteGeofence extends Model
{
    use HasEffectiveDating;

    public const MODES = ['fixed', 'mobile'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
