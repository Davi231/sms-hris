<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Config\Parameters;
use App\Modules\Employee\EmployeeBankReader;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Employee\SensitiveData;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * EMP-004: permintaan perubahan SENSITIF (identity: NIK/nama/tanggal lahir/dll sesuai parameter; bank: rekening) lewat approval APR.
 * Nilai baru tersimpan terenkripsi dan TIDAK berlaku sebelum disetujui; rekening yang pending tidak terbaca payroll (UAT-EMP).
 * Boleh diajukan HR (EMP.submit) atau employee sendiri (EMP.submit scope own).
 */
class SubmitSensitiveChange
{
    use Idempotent;

    public const TYPES = ['identity' => 'emp.identity', 'bank' => 'emp.bank'];

    public function __construct(
        private readonly EmployeeRules $rules, private readonly SensitiveData $sensitive, private readonly Parameters $parameters,
        private readonly EmployeeBankReader $bank, private readonly ApprovalEngine $engine,
    ) {}

    /** @param array<string, mixed> $payload */
    public function handle(User $actor, Employee $employee, string $kind, array $payload, ?string $reason, string $idempotencyKey): ?ApprovalRequest
    {
        Gate::forUser($actor)->authorize('EMP.submit', $employee);

        if (! isset(self::TYPES[$kind])) {
            throw ValidationException::withMessages(['kind' => __('emp::emp.errors.kind')]);
        }

        [$values, $fields, $summary] = $kind === 'bank' ? $this->bankPayload($employee, $payload) : $this->identityPayload($employee, $payload);
        $result = null;

        $this->once('emp.change.'.$idempotencyKey, function () use ($actor, $employee, $kind, $values, $fields, $summary, $reason, $idempotencyKey, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->status === 'inactive') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.inactive')]);
            }

            if (EmployeeChange::query()->where('employee_id', $locked->id)->where('kind', $kind)->where('status', 'in_review')->exists()) {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.change_pending')]);
            }

            $change = EmployeeChange::create([
                'employee_id' => $locked->id, 'kind' => $kind, 'status' => 'draft', 'payload_enc' => $this->sensitive->encrypt(json_encode($values)), 'fields' => $fields, 'summary' => $summary,
                'reason' => $reason ? mb_substr(trim($reason), 0, 500) : null, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(),
            ]);

            $result = $this->engine->submit($change, self::TYPES[$kind], $actor, $locked->employee_number.' · '.$locked->full_name, 'emp.engine.'.$idempotencyKey);
        });

        return $result;
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: array<string, mixed>} */
    private function identityPayload(Employee $employee, array $payload): array
    {
        $allowed = array_values(array_intersect(EmployeeRules::IDENTITY_FIELDS, (array) $this->parameters->get('emp.sensitive_fields'))); // TODO-DEC-01

        if ($payload === [] || array_diff(array_keys($payload), $allowed) !== []) {
            throw ValidationException::withMessages(['fields' => __('emp::emp.errors.not_sensitive', ['allowed' => implode(', ', array_map(fn ($f) => __('emp::emp.fields.'.$f), $allowed))])]);
        }

        $values = $this->rules->normalize($payload);
        $this->rules->assertNikUnique($values['nik'] ?? null, $employee->id);

        $summary = [];
        foreach ($values as $field => $value) {
            $summary[$field] = $field === 'nik' ? ['masked' => true, 'after' => $value === null ? null : $this->sensitive->maskNik($value)] : ['before' => $employee->{$field} instanceof \DateTimeInterface ? $employee->{$field}->format('Y-m-d') : $employee->{$field}, 'after' => $value];
        }

        return [$values, array_keys($values), $summary];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: array<string, mixed>} */
    private function bankPayload(Employee $employee, array $payload): array
    {
        $number = preg_replace('/\s+/', '', (string) ($payload['account_number'] ?? ''));
        $name = trim((string) ($payload['bank_name'] ?? ''));
        $holder = trim((string) ($payload['account_holder'] ?? ''));
        $errors = [];

        if ($name === '' || mb_strlen($name) > 100) {
            $errors['bank_name'] = __('emp::emp.errors.bank_name');
        }

        if (! preg_match('/^\d{6,30}$/', $number)) {
            $errors['account_number'] = __('emp::emp.errors.account_number');
        }

        if ($holder === '' || mb_strlen($holder) > 150) {
            $errors['account_holder'] = __('emp::emp.errors.account_holder');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $current = $this->bank->activeOn($employee, BusinessDate::now());

        return [
            ['bank_name' => $name, 'account_number' => $number, 'account_holder' => $holder], ['bank_name', 'account_number', 'account_holder'],
            ['bank_name' => ['before' => $current?->bank_name, 'after' => $name], 'account_number' => ['masked' => true, 'before' => $current?->account_masked, 'after' => $this->sensitive->maskAccount($number)],
                'account_holder' => ['before' => $current?->account_holder, 'after' => $holder]],
        ];
    }
}
