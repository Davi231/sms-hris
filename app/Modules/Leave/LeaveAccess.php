<?php

namespace App\Modules\Leave;

use App\Modules\Employee\Models\Employee;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;

/** Sasaran izin data cuti (atribut karyawan dari EmployeeRecordScope). Master jenis cuti berlaku seluruh perusahaan. TODO-DEC-08 */
class LeaveAccess
{
    public function __construct(private readonly EmployeeRecordScope $scope) {}

    /** @return array<string, mixed> */
    public function attributes(Employee $employee, ?int $projectId, ?int $siteId): array
    {
        return $this->scope->attributes($employee, $projectId, $siteId);
    }

    /** Karyawan sebagai objek izin (saldo, pengajuan atas nama), menurut penempatannya pada tanggal itu. */
    public function employee(Employee $employee, ?string $date = null): ScopedResource
    {
        return $this->scope->subject($employee, $date);
    }

    public function company(): ScopedResource
    {
        return new SimulatedResource([]);
    }
}
