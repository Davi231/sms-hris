<?php

namespace App\Modules\Shift;

use App\Modules\Shift\Models\ShiftEntry;
use Illuminate\Support\Collection;

/**
 * Pintu baca untuk modul lain (ATT, LEV, OVT, PAY). Hanya jadwal TERBIT yang berlaku. Simpan `id` baris pada transaksi: baris itu tidak pernah
 * berubah, jadi `find()` tetap mengembalikan jam yang berlaku saat kejadian walaupun jadwal direvisi.
 */
class ShiftReader
{
    /** Jadwal berlaku (shift atau libur) pada tanggal kerja; null = belum ada jadwal. */
    public function on(int $employeeId, string $date): ?ShiftEntry
    {
        return $this->between($employeeId, $date, $date)->first();
    }

    /** @return Collection<int, ShiftEntry> */
    public function between(int $employeeId, string $from, string $to): Collection
    {
        return ShiftEntry::query()->where('employee_id', $employeeId)->where('state', 'published')->whereIn('kind', ['shift', 'off'])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->with('site')->orderBy('work_date')->get();
    }

    public function find(int $entryId): ?ShiftEntry
    {
        return ShiftEntry::query()->find($entryId);
    }
}
