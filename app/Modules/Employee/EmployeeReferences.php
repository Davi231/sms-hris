<?php

namespace App\Modules\Employee;

use Carbon\CarbonInterface;
use Closure;

/**
 * Rujukan ke employee dari modul lain (ASN: penempatan aktif; PAY; dst.). Employee yang masih dirujuk tidak boleh dinonaktifkan.
 * Modul pemilik mendaftarkan pencacahnya: `register(fn (int $employeeId, CarbonInterface $on): int => ...)`.
 */
class EmployeeReferences
{
    /** @var list<Closure> */
    private array $counters = [];

    public function register(Closure $counter): void
    {
        $this->counters[] = $counter;
    }

    public function count(int $employeeId, CarbonInterface $on): int
    {
        return array_sum(array_map(fn (Closure $c) => (int) $c($employeeId, $on), $this->counters));
    }
}
