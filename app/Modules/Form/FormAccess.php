<?php

namespace App\Modules\Form;

use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormAssignment;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;

/**
 * Sasaran izin FRM (keputusan pemilik proyek 2026-11-29, TODO-DEC-08): template berlaku seluruh perusahaan (menyusun, menerbitkan, dan
 * penugasan per layanan butuh scope perusahaan); penugasan proyek mengikuti scope proyek; penugasan individu mengikuti karyawannya (unit,
 * proyek, site). Melihat definisi template cukup memiliki FRM.view.
 */
class FormAccess
{
    public function __construct(private readonly EmployeeRecordScope $employees) {}

    public function company(): ScopedResource
    {
        return new SimulatedResource([]);
    }

    public function project(int $projectId): ScopedResource
    {
        return new SimulatedResource(['project' => [$projectId]]);
    }

    /** Karyawan menurut penempatan pada tanggal itu. */
    public function employee(Employee $employee, ?string $date = null): ScopedResource
    {
        return $this->employees->subject($employee, $date);
    }

    public function assignment(FormAssignment $assignment): ScopedResource
    {
        return match ($assignment->target_type) {
            'project' => $this->project($assignment->project_id),
            'employee' => $this->employee($assignment->employee),
            default => $this->company(),
        };
    }
}
