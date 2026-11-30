<?php

namespace App\Modules\Site;

use App\Modules\Site\Models\SiteGeofence;
use Carbon\CarbonInterface;

/** Kebijakan lokasi yang berlaku pada tanggal kerja (tanggal lokal site). ATT menyimpan id/versi baris ini pada transaksinya. */
class GeofenceReader
{
    public function on(int $siteId, CarbonInterface|string $date): ?SiteGeofence
    {
        return SiteGeofence::query()->where('site_id', $siteId)->effectiveOn($date)->orderByDesc('version')->first();
    }
}
