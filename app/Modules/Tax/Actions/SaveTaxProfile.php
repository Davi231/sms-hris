<?php

namespace App\Modules\Tax\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\SensitiveData;
use App\Modules\Shift\ShiftRules;
use App\Modules\Tax\Models\TaxProfile;
use App\Modules\Tax\TaxRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Facades\Gate;

/** TAX-001: profil pajak versi baru; nomor pajak terenkripsi. */
class SaveTaxProfile
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly SensitiveData $sensitive, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?TaxProfile
    {
        $employee = Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first() ?? TaxRules::fail('employee_number', 'employee');
        Gate::forUser($actor)->authorize('TAX.calculate', $this->scope->subject($employee));

        $result = null;

        $this->once('tax.profile.'.$idempotencyKey, function () use ($actor, $employee, $data, &$result) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $status = strtoupper(trim((string) ($data['tax_status'] ?? '')));

            if ($status === '' || mb_strlen($status) > 20) {
                TaxRules::fail('tax_status', 'status');
            }

            $number = preg_replace('/[^0-9]/', '', (string) ($data['tax_number'] ?? ''));
            $latest = TaxProfile::query()->where('employee_id', $employee->id)->orderByDesc('version')->first();
            $row = TaxProfile::create(['employee_id' => $employee->id, 'version' => ($latest?->version ?? 0) + 1, 'tax_status' => $status,
                'tax_number_enc' => $number === '' ? $latest?->tax_number_enc : $this->sensitive->encrypt($number), 'tax_number_masked' => $number === '' ? $latest?->tax_number_masked : $this->sensitive->maskNik($number),
                'effective_from' => ShiftRules::date($data['effective_from'] ?? null, 'effective_from'), 'created_by' => $actor->getKey()]);
            $this->audit->record('tax.profile.saved', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['employee_id' => $employee->id]);
            $result = $row;
        });

        return $result;
    }
}
