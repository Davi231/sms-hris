<?php

namespace App\Modules\Assignment;

use App\Modules\Assignment\Models\Assignment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/** ASN-004: penempatan yang berlaku pada tanggal kerja (tanggal lokal site). Dipakai SHF, ATT, WRK, PAY; simpan id penempatan pada transaksinya. */
class PlacementReader
{
    /** @return Collection<int, Assignment> lebih dari satu hanya bila multi-penempatan diizinkan */
    public function on(int $employeeId, CarbonInterface|string $date): Collection
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return Assignment::query()->where('employee_id', $employeeId)->covering($day)->orderBy('start_date')->orderBy('id')->get();
    }
}
