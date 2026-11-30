<?php

namespace App\Modules\Benefit\Actions;

use App\Models\User;
use App\Modules\Benefit\BenefitRules;
use App\Modules\Benefit\Models\BenefitProgram;
use App\Modules\Benefit\Models\Enrollment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** BEN-001/004: kepesertaan bertanggal efektif; baris sebelumnya ditutup sehari sebelumnya, tidak ditimpa. */
class SaveEnrollment
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Enrollment
    {
        $employee = Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first() ?? BenefitRules::fail('employee_number', 'employee');
        Gate::forUser($actor)->authorize('BEN.maintain', $this->scope->subject($employee));

        $result = null;

        $this->once('ben.enroll.'.$idempotencyKey, function () use ($actor, $employee, $data, &$result) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $program = BenefitProgram::query()->where('status', 'active')->find((int) ($data['program_id'] ?? 0)) ?? BenefitRules::fail('program_id', 'program');
            $from = ShiftRules::date($data['effective_from'] ?? null, 'effective_from');
            $status = in_array($data['status'] ?? null, ['active', 'inactive'], true) ? $data['status'] : 'active';
            $number = trim((string) ($data['member_number'] ?? ''));
            $latest = Enrollment::query()->where('employee_id', $employee->id)->where('program_id', $program->id)->orderByDesc('effective_from')->first();

            if ($latest !== null && $latest->effective_from->toDateString() >= $from) {
                BenefitRules::fail('effective_from', 'overlap');
            }

            $latest?->update(['effective_to' => Carbon::parse($from)->subDay()->toDateString()]);
            $row = Enrollment::create(['employee_id' => $employee->id, 'program_id' => $program->id, 'member_number' => $number === '' ? null : mb_substr($number, 0, 50), 'status' => $status, 'effective_from' => $from, 'created_by' => $actor->getKey()]);
            $this->audit->record('benefit.enrollment.saved', actor: $actor, object: $row, critical: true, metadata: ['employee_id' => $employee->id, 'program' => $program->code, 'status' => $status, 'from' => $from]);
            $result = $row;
        });

        return $result;
    }
}
