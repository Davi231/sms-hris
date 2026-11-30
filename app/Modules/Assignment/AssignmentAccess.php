<?php

namespace App\Modules\Assignment;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Support\Time\BusinessDate;

/** Objek yang dicek izinnya: melihat juga mengikuti scope unit employee; mengelola hanya proyek, site, dan wilayah. TODO-DEC-08 */
class AssignmentAccess
{
    public function __construct(private readonly EmployeeEmploymentReader $employments) {}

    public function subject(Assignment $assignment, string $permission): Assignment
    {
        if ($permission !== 'ASN.view') {
            return $assignment;
        }

        $employee = Employee::query()->find($assignment->employee_id);

        return $assignment->withUnit($employee === null ? null : $this->employments->on($employee, BusinessDate::now())?->unit_id);
    }
}
