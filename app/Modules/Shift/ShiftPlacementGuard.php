<?php

namespace App\Modules\Shift;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Shift\Models\ShiftEntry;
use App\Support\Locale\DateText;

/**
 * ASN-003 (keputusan pemilik proyek 2026-11-28): penempatan tidak dipendekkan, dimutasi, atau dibatalkan selama ada jadwal terbit (atau menunggu
 * persetujuan) sesudah hari terakhirnya. Jadwalnya ditarik lalu diterbitkan lebih dulu.
 */
class ShiftPlacementGuard
{
    public function check(Assignment $placement, string $lastDay): ?string
    {
        $blocking = ShiftEntry::query()->where('assignment_id', $placement->id)->whereIn('state', ['published', 'in_review'])->whereIn('kind', ['shift', 'off'])
            ->whereDate('work_date', '>', $lastDay);

        // Tanggal yang versi terbitnya sudah ditarik tidak lagi tercatat sebagai terbit (digantikan baris "none").
        return $blocking->exists() ? __('shf::shf.errors.placement_has_shifts', ['date' => DateText::date($lastDay)]) : null;
    }
}
