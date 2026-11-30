<?php

namespace App\Modules\Manpower;

use App\Modules\Project\Models\ProjectQuota;
use Illuminate\Support\Collection;

/**
 * Cara kuota satu jabatan pada satu proyek dan tanggal: per site ATAU "semua site" (keputusan pemilik proyek 2026-11-26: tidak dicampur).
 * Baris bernilai 0 pada cara yang tidak dipakai diabaikan, sehingga pindah cara dilakukan dengan menolkan kuota lama. TODO-DEC-01
 */
class QuotaSlots
{
    /**
     * @param  Collection<int, ProjectQuota>  $lines  kuota berlaku untuk SATU jabatan
     * @return 'site'|'project'|'mixed'|'none'
     */
    public function mode(Collection $lines): string
    {
        $sites = $lines->whereNotNull('site_id');
        $wide = $lines->whereNull('site_id');
        $siteUsed = $sites->contains(fn (ProjectQuota $q) => $q->quota > 0);
        $wideUsed = $wide->contains(fn (ProjectQuota $q) => $q->quota > 0);

        return match (true) {
            $siteUsed && $wideUsed => 'mixed',
            $siteUsed => 'site',
            $wideUsed => 'project',
            $sites->isNotEmpty() => 'site',
            $wide->isNotEmpty() => 'project',
            default => 'none',
        };
    }
}
