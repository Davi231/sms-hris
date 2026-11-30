<?php

namespace App\Modules\Employee;

use Closure;

/**
 * Titik sambung EMP dengan modul penempatan (ASN): scope proyek, site, dan wilayah pada data employee mengikuti penempatan yang berjalan hari ini.
 * Tanpa penyedia, scope itu tidak pernah cocok (default deny).
 */
class EmployeeIntegrations
{
    /** @var list<array{0: Closure, 1: Closure}> */
    private array $placements = [];

    /**
     * $attributes: fn (int $employeeId): array<string, list<int>> (project/site/region);
     * $employeeIds: fn (string $scopeType, list<int> $refs): Builder subkueri berisi employee_id.
     */
    public function registerPlacementScope(Closure $attributes, Closure $employeeIds): void
    {
        $this->placements[] = [$attributes, $employeeIds];
    }

    /** @var list<array{0: Closure, 1: Closure}> */
    private array $sites = [];

    /**
     * Site karyawan untuk direktori (EMP-001).
     * $options: fn (Builder $visibleEmployeeIds): array<int, string> site_id => nama, yang sedang dipakai karyawan itu;
     * $current: fn (list<int> $employeeIds): array<int, list<string>> employee_id => nama site hari ini.
     */
    public function registerSites(Closure $options, Closure $current): void
    {
        $this->sites[] = [$options, $current];
    }

    /** @return array<int, string> */
    public function siteOptions(mixed $visibleEmployeeIds): array
    {
        $merged = [];

        foreach ($this->sites as [$options]) {
            $merged += $options($visibleEmployeeIds);
        }

        return $merged;
    }

    /** @param list<int> $employeeIds @return array<int, list<string>> */
    public function currentSites(array $employeeIds): array
    {
        $merged = [];

        foreach ($this->sites as [, $current]) {
            foreach ($current($employeeIds) as $employee => $names) {
                $merged[$employee] = array_values(array_unique(array_merge($merged[$employee] ?? [], $names)));
            }
        }

        return $merged;
    }

    /** @return array<string, list<int>> */
    public function scopeAttributes(int $employeeId): array
    {
        $merged = [];

        foreach ($this->placements as [$attributes]) {
            foreach ($attributes($employeeId) as $type => $ids) {
                $merged[$type] = array_values(array_unique(array_merge($merged[$type] ?? [], $ids)));
            }
        }

        return $merged;
    }

    /** @param list<int> $refs @return list<mixed> subkueri employee_id */
    public function employeeIdQueries(string $scopeType, array $refs): array
    {
        return array_map(fn (array $p) => $p[1]($scopeType, $refs), $this->placements);
    }
}
