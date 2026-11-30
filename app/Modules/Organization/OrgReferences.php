<?php

namespace App\Modules\Organization;

use Carbon\CarbonInterface;
use Closure;

/**
 * Pencacah rujukan ke unit/jabatan dari modul lain (EMP, ASN, dst.). Unit atau jabatan yang masih dirujuk tidak boleh dinonaktifkan (EX-ORG).
 * Modul pemilik mendaftarkan pencacahnya saat boot: `register('unit', fn (int $id, CarbonInterface $on): int => ...)`.
 */
class OrgReferences
{
    /** @var array<string, list<Closure>> */
    private array $counters = [];

    public function register(string $kind, Closure $counter): void
    {
        $this->counters[$kind][] = $counter;
    }

    public function count(string $kind, int $id, CarbonInterface $on): int
    {
        return array_sum(array_map(fn (Closure $c) => (int) $c($id, $on), $this->counters[$kind] ?? []));
    }
}
