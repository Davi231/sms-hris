<?php

namespace App\Modules\Employee;

use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeEmployment;
use Carbon\CarbonInterface;

/** Hubungan kerja (unit, jabatan) yang berlaku pada tanggal tertentu. Versi lama tidak pernah diubah. */
class EmployeeEmploymentReader
{
    public function on(Employee $employee, CarbonInterface $on): ?EmployeeEmployment
    {
        return EmployeeEmployment::query()->where('employee_id', $employee->id)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    /** Subkueri id employee yang hubungan kerja berlakunya (pada tanggal itu) punya $column di antara $values. @param list<int> $values */
    public function employeeIdsWhere(string $column, array $values, CarbonInterface $on)
    {
        $day = $on->toDateString();

        return EmployeeEmployment::query()->select('employee_id')->whereIn($column, $values)->whereDate('effective_from', '<=', $day)
            ->whereNotExists(function ($q) use ($day) {
                $q->from('employee_employments as e2')->whereColumn('e2.employee_id', 'employee_employments.employee_id')->whereDate('e2.effective_from', '<=', $day)
                    ->where(fn ($w) => $w->whereColumn('e2.effective_from', '>', 'employee_employments.effective_from')
                        ->orWhere(fn ($x) => $x->whereColumn('e2.effective_from', 'employee_employments.effective_from')->whereColumn('e2.version', '>', 'employee_employments.version')));
            });
    }
}
