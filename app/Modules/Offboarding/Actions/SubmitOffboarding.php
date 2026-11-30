<?php

namespace App\Modules\Offboarding\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Offboarding\OffboardingRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** OFF-001: ajukan (atau ajukan ulang) proses keluar dengan alasan dan tanggal efektif. */
class SubmitOffboarding
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  employee_number, type, effective_date, reason */
    public function handle(User $actor, array $data, string $idempotencyKey, ?OffboardingCase $case = null): ?OffboardingCase
    {
        $employee = $case?->employee ?? Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first() ?? OffboardingRules::fail('employee_number', 'employee');
        $subject = $this->scope->subject($employee);
        Gate::forUser($actor)->authorize('OFF.submit', $case ?? $subject);
        Gate::forUser($actor)->authorize($case ? 'OFF.update' : 'OFF.create', $case ?? $subject);

        if ((int) $employee->user_id === (int) $actor->getKey()) {
            OffboardingRules::fail('employee_number', 'self');
        }

        $type = (string) ($data['type'] ?? '');
        $date = (string) ($data['effective_date'] ?? '');
        $reason = trim((string) ($data['reason'] ?? ''));

        if (! in_array($type, OffboardingCase::TYPES, true)) {
            OffboardingRules::fail('type', 'type');
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            OffboardingRules::fail('effective_date', 'date');
        }

        if ($reason === '' || mb_strlen($reason) > 1000) {
            OffboardingRules::fail('reason', 'reason');
        }

        $result = null;

        $this->once('off.submit.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $employee, $case, $type, $date, $reason, $idempotencyKey, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->status === 'inactive') {
                OffboardingRules::fail('employee_number', 'inactive');
            }

            if ($locked->join_date && $date < $locked->join_date->toDateString()) {
                OffboardingRules::fail('effective_date', 'before_join');
            }

            $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $locked->id)->covering(BusinessDate::today())->orderBy('id')->first();
            $row = $case ? OffboardingCase::query()->lockForUpdate()->findOrFail($case->id) : new OffboardingCase(['employee_id' => $locked->id, 'created_by' => $actor->getKey(), 'status' => 'draft', 'version' => 1]);

            if ($case && $row->getAttribute('status') !== 'returned') {
                OffboardingRules::fail('reason', 'status');
            }

            $row->fill(['project_id' => $placement?->project_id, 'site_id' => $placement?->site_id, 'type' => $type, 'effective_date' => $date, 'reason' => $reason, 'last_edited_by' => $actor->getKey(), 'open_key' => 'emp-'.$locked->id]);

            if ($case) {
                $row->version++;
            }

            try {
                $row->save();
            } catch (UniqueConstraintViolationException) {
                OffboardingRules::fail('employee_number', 'open');
            }

            $this->engine->submit($row, 'off.request', $actor, $row->number().' · '.$locked->employee_number, 'off.engine.'.$actor->getKey().'.'.$idempotencyKey);
            $this->audit->record('offboarding.case.submitted', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['type' => $type, 'effective_date' => $date]);
            $result = $row->fresh();
        });

        return $result;
    }
}
