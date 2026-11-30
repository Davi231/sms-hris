<?php

namespace App\Modules\Employee\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeBankAccount;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Employee\SensitiveData;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan hasil approval pada permintaan perubahan, di dalam transaksi keputusan. Saat DISETUJUI, nilai diterapkan (identitas) atau
 * dibuat versi rekening baru; aturan (NIK unik, employee belum nonaktif) diperiksa ULANG dan, bila gagal, keputusan dibatalkan.
 */
class ApplyEmployeeOutcome
{
    public function __construct(private readonly SensitiveData $sensitive, private readonly EmployeeRules $rules, private readonly CreateEmployee $creator, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->change($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $change = $this->change($event->request);

        if ($change === null) {
            return;
        }

        if ($event->outcome !== 'approved') {
            $change->update(['status' => $event->outcome]); // rejected | returned | cancelled

            return;
        }

        $employee = Employee::query()->lockForUpdate()->findOrFail($change->employee_id);

        if ($employee->status === 'inactive') {
            throw ValidationException::withMessages(['employee' => __('emp::emp.errors.inactive')]);
        }

        $payload = $change->payload();

        if ($change->kind === 'identity') {
            $this->rules->assertNikUnique($payload['nik'] ?? null, $employee->id);
            $employee->update($this->creator->columns($payload));
        } else {
            $last = EmployeeBankAccount::query()->where('employee_id', $employee->id)->max('version');
            EmployeeBankAccount::create([
                'employee_id' => $employee->id, 'version' => (int) $last + 1, 'bank_name' => $payload['bank_name'], 'account_number_enc' => $this->sensitive->encrypt($payload['account_number']),
                'account_masked' => $this->sensitive->maskAccount($payload['account_number']), 'account_holder' => $payload['account_holder'], 'effective_from' => BusinessDate::today(),
                'change_id' => $change->id, 'approved_by' => $event->request->finalized_by,
            ]);
        }

        $change->update(['status' => 'approved', 'approved_by' => $event->request->finalized_by, 'approved_at' => now()]);
        $this->audit->record('employee.change.applied', actor: $event->request->finalized_by, object: $employee, critical: true, metadata: ['kind' => $change->kind, 'fields' => $change->fields, 'change' => $change->id]);
    }

    private function change($request): ?EmployeeChange
    {
        return $request->subject_type === EmployeeChange::class ? EmployeeChange::query()->lockForUpdate()->find($request->subject_id) : null;
    }
}
