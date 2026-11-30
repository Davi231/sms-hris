<?php

namespace App\Modules\Employee;

use Closure;

/**
 * Tab tambahan pada detail karyawan (portal Management) yang diisi modul lain, mis. riwayat penempatan dari ASN.
 * Tab hanya tampil dan hanya dirender bila pengguna punya izinnya; penyedia tetap membatasi isinya menurut scope.
 */
class EmployeePanels
{
    /** @var array<string, array{label: string, permission: string, render: Closure}> */
    private array $panels = [];

    /** $render: fn (Employee $employee, Request $request): View */
    public function register(string $key, string $labelKey, string $permission, Closure $render): void
    {
        $this->panels[$key] = ['label' => $labelKey, 'permission' => $permission, 'render' => $render];
    }

    /** @return array<string, array{label: string, permission: string, render: Closure}> */
    public function all(): array
    {
        return $this->panels;
    }
}
