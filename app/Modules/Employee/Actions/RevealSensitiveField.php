<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeBankReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\SensitiveData;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Validation\ValidationException;

/**
 * Membuka NIK atau nomor rekening LENGKAP (daftar dan detail selalu dimasking). Butuh EMP.view pada scope employee itu DAN hak field
 * (employee.nik / employee.bank_account, level view) pada penugasan yang sama. Pembukaan dicatat kritis SEBELUM nilai dikembalikan;
 * audit gagal = tidak ada nilai.
 */
class RevealSensitiveField
{
    public const FIELDS = ['nik' => 'employee.nik', 'bank_account' => 'employee.bank_account'];

    public function __construct(private readonly AccessEvaluator $evaluator, private readonly SensitiveData $sensitive, private readonly EmployeeBankReader $bank, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, string $field): ?string
    {
        if (! isset(self::FIELDS[$field])) {
            throw ValidationException::withMessages(['field' => __('emp::emp.errors.kind')]);
        }

        $this->evaluator->decide($actor, 'EMP.view', $employee, null, ['field' => self::FIELDS[$field], 'level' => 'view'])->toResponse()->authorize();

        $value = $field === 'nik'
            ? ($employee->nik_enc ? $this->sensitive->decrypt($employee->nik_enc) : null)
            : ($this->bank->activeOn($employee, BusinessDate::now())?->accountNumber());

        $this->audit->record('employee.sensitive.revealed', actor: $actor, object: $employee, critical: true, metadata: ['field' => $field]);

        return $value;
    }
}
