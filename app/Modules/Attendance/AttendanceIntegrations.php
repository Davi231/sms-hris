<?php

namespace App\Modules\Attendance;

use Closure;
use Illuminate\Support\Collection;

/**
 * Titik sambung ATT dengan modul yang membebaskan hari dari absensi (LEV). Penyedia:
 * fn (iterable<int> $employeeIds, string $from, string $to): Collection<array{employee_id: int, date: string}> (hanya yang disahkan).
 */
class AttendanceIntegrations
{
    /** @var list<Closure> */
    private array $leave = [];

    public function registerLeave(Closure $provider): void
    {
        $this->leave[] = $provider;
    }

    /** @return Collection<string, true> kunci "employee:tanggal" */
    public function leaveDays(iterable $employeeIds, string $from, string $to): Collection
    {
        return collect($this->leave)->flatMap(fn (Closure $provider) => $provider($employeeIds, $from, $to))->mapWithKeys(fn (array $day) => [$day['employee_id'].':'.$day['date'] => true]);
    }

    public function onLeave(int $employeeId, string $date): bool
    {
        return $this->leaveDays([$employeeId], $date, $date)->isNotEmpty();
    }
}
