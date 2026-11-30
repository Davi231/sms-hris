<?php

namespace App\Modules\Project;

use App\Modules\Project\Models\ProjectQuota;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Pintu baca kuota yang DISAHKAN untuk MAN (shortage/fulfillment dihitung di MAN). Hanya versi aktif yang terbaca; null = belum ada kuota. */
class QuotaReader
{
    public function quotaOn(int $projectId, int $positionId, ?int $siteId, CarbonInterface $on): ?ProjectQuota
    {
        return ProjectQuota::query()->where('project_id', $projectId)->where('slot_key', ProjectQuota::slotKey($positionId, $siteId))->where('status', 'active')
            ->whereDate('effective_from', '<=', $on->toDateString())->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    /** @return Collection<string, ProjectQuota> slot_key => kuota berlaku pada tanggal itu */
    public function linesOn(int $projectId, CarbonInterface $on)
    {
        return ProjectQuota::query()->where('project_id', $projectId)->where('status', 'active')->whereDate('effective_from', '<=', $on->toDateString())
            ->orderBy('effective_from')->orderBy('version')->get()->keyBy('slot_key');
    }
}
