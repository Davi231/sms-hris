<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * EMP-002/004: perubahan LANGSUNG pada profil. Kontak dan field yang tidak ditandai sensitif langsung berlaku dengan histori. Field sensitif
 * (parameter `emp.sensitive_fields`, TODO-DEC-01) hanya boleh langsung selama profil masih draf/validated; setelah aktif harus lewat
 * SubmitSensitiveChange (approval). Employee nonaktif tidak diubah.
 */
class UpdateEmployeeProfile
{
    use Idempotent;

    public function __construct(
        private readonly EmployeeRules $rules, private readonly CreateEmployee $creator, private readonly Parameters $parameters, private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, Employee $employee, array $data, string $idempotencyKey, bool $own = false, ?string $expectedVersion = null): ?Employee
    {
        if ($own) {
            Gate::forUser($actor)->authorize('EMP.submit', $employee);
            abort_unless($employee->user_id === $actor->getKey(), 404);
            $data = array_intersect_key($data, array_flip(EmployeeRules::CONTACT_FIELDS)); // data sendiri: hanya kontak, tanpa EMP.update
        } else {
            Gate::forUser($actor)->authorize('EMP.update', $employee);
        }

        $fields = $this->rules->normalize($data);
        $result = null;

        $this->once('emp.profile.'.$idempotencyKey, function () use ($actor, $employee, $fields, $expectedVersion, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            RecordVersion::assert($expectedVersion, $locked);

            if ($locked->status === 'inactive') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.inactive')]);
            }

            $sensitive = array_values(array_intersect(array_keys($fields), $this->sensitiveFields()));

            if ($sensitive !== [] && in_array($locked->status, ['active'], true)) {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.use_change_request')]);
            }

            if (array_key_exists('nik', $fields)) {
                $this->rules->assertNikUnique($fields['nik'], $locked->id);
            }

            $before = $locked->only(array_diff(array_keys($fields), ['nik']));
            $locked->update($this->creator->columns($fields));
            $changed = array_keys(array_filter($fields, fn ($v, $k) => $k === 'nik' ? true : (string) ($before[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH));

            if ($changed === []) {
                $result = $locked;

                return;
            }

            $summary = [];
            foreach ($changed as $field) {
                $summary[$field] = in_array($field, $sensitive, true) ? ['masked' => true] : ['before' => $before[$field] ?? null, 'after' => $fields[$field]];
            }

            EmployeeChange::create(['employee_id' => $locked->id, 'kind' => 'profile', 'status' => 'applied', 'fields' => $changed, 'summary' => $summary, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('employee.profile.updated', actor: $actor, object: $locked, critical: true, metadata: ['fields' => $changed]);

            $result = $locked->fresh();
        });

        return $result;
    }

    /** @return list<string> */
    public function sensitiveFields(): array
    {
        return (array) $this->parameters->get('emp.sensitive_fields'); // TODO-DEC-01
    }
}
