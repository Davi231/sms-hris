<?php

namespace App\Modules\Benefit;

use App\Modules\Benefit\Models\Enrollment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use Illuminate\Support\Collection;

/** BEN-003 / EX-BEN: peserta aktif tanpa iuran pada payroll, iuran tanpa kepesertaan aktif, dan nomor peserta kosong masuk daftar pengecualian. */
class BenefitReconciliation
{
    /** @param list<int> $employeeIds @return Collection<int, array{employee: string, program: string, issue: string}> */
    public function exceptions(PayrollPeriod $period, array $employeeIds): Collection
    {
        $on = $period->period_end->toDateString();
        $enrolled = Enrollment::query()->whereIn('employee_id', $employeeIds)->where('status', 'active')->whereDate('effective_from', '<=', $on)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on))->with(['employee', 'program'])->get();
        $results = PayResult::query()->where('period_id', $period->id)->whereIn('employee_id', $employeeIds)->with('employee')->get()->keyBy('employee_id');
        $out = collect();
        $row = fn ($employee, string $program, string $issue) => ['employee' => $employee->employee_number.' · '.$employee->full_name, 'program' => $program, 'issue' => $issue];

        foreach ($enrolled as $e) {
            if ($e->member_number === null) {
                $out->push($row($e->employee, $e->program->code, 'no_number'));
            }

            if (! collect($results->get($e->employee_id)?->lines ?? [])->contains('code', 'BEN-'.$e->program->code)) {
                $out->push($row($e->employee, $e->program->code, 'not_in_payroll'));
            }
        }

        foreach ($results as $employeeId => $result) {
            foreach (collect($result->lines)->where('source', 'benefit')->pluck('code')->unique() as $code) {
                if (! $enrolled->contains(fn ($e) => $e->employee_id === $employeeId && 'BEN-'.$e->program->code === $code)) {
                    $out->push($row($result->employee, substr($code, 4), 'not_enrolled'));
                }
            }
        }

        return $out;
    }
}
