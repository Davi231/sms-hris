<?php

namespace App\Modules\Site;

use App\Modules\Site\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** SITE-004: hanya site Active dengan kebijakan lokasi pada tanggal itu yang menerima jadwal baru. SHF memanggil ini. */
class SiteGate
{
    public function __construct(private readonly GeofenceReader $fences) {}

    /** @param CarbonInterface|null $on tanggal kerja lokal site; null = hari ini di zona site */
    public function assertCanReceiveSchedules(Site|int $site, ?CarbonInterface $on = null): Site
    {
        $site = $site instanceof Site ? $site->fresh() : Site::query()->find($site);

        if ($site === null || $site->status !== 'active') {
            throw ValidationException::withMessages(['site' => __('site::site.errors.not_schedulable')]);
        }

        if ($this->fences->on($site->id, $on ?? $site->today()) === null) {
            throw ValidationException::withMessages(['site' => __('site::site.errors.no_location')]);
        }

        return $site;
    }
}
