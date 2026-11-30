<?php

namespace App\Modules\Payroll;

use App\Modules\Attendance\AttendanceSummaryReader;
use App\Modules\Benefit\BenefitCalculator;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveReader;
use App\Modules\Overtime\OvertimeReader;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\Models\SalaryStructure;

/**
 * H.2 Snapshot: versi struktur gaji, kepesertaan benefit dan parameternya, serta input tervalidasi pada cut-off. Hanya yang sudah sah yang
 * dihitung; yang belum selesai menjadi catatan, bukan nol.
 */
class PayrollSnapshot
{
    public function __construct(
        private readonly AttendanceSummaryReader $attendance, private readonly LeaveReader $leave, private readonly OvertimeReader $overtime, private readonly BenefitCalculator $benefits,
    ) {}

    /** @return array<string, mixed> tanpa struktur gaji pada periode itu hanya berisi penanda `missing_salary` */
    public function build(PayrollPeriod $period, Employee $employee, ?string $leftOn = null): array
    {
        [$from, $to] = [$period->period_start->toDateString(), $period->period_end->toDateString()];
        $salary = SalaryStructure::query()->where('employee_id', $employee->id)->whereDate('effective_from', '<=', $to)->orderByDesc('effective_from')->orderByDesc('version')->first();

        if ($salary === null) {
            return ['missing_salary' => true];
        }

        $attendance = $this->attendance->summary($employee->id, $from, $to);

        return [
            'salary_version' => $salary->version, 'salary_effective' => $salary->effective_from->toDateString(), 'components' => $salary->components,
            'attendance' => $attendance,
            'unpaid_leave_days' => $this->leave->approved([$employee->id], $from, $to)->where('paid', false)->count(),
            'overtime_minutes' => (int) $this->overtime->verified([$employee->id], $from, $to)->sum('minutes'),
            'benefits' => $this->benefits->snapshot($employee->id, $to),
            'left_on' => $leftOn,
            'joined_in_period' => $employee->join_date !== null && (string) substr((string) $employee->join_date, 0, 10) > $from,
        ];
    }
}
