<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\AttendancePolicy;

/** Kebijakan absensi site yang berlaku pada tanggal kerja. */
class PolicyReader
{
    public function selfieRequired(int $siteId, string $workDate): bool
    {
        // Keputusan pemilik proyek 2026-11-28: bawaan tidak wajib (minimasi data). TODO-DEC-02
        return (bool) AttendancePolicy::query()->where('site_id', $siteId)->whereDate('effective_from', '<=', $workDate)
            ->orderByDesc('effective_from')->orderByDesc('version')->value('selfie_required');
    }
}
