<?php

namespace App\Modules\Onboarding\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Onboarding\Onboarding;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Onboarding manual untuk karyawan draf/divalidasi yang tidak lewat rekrutmen. */
class CreateOnboarding
{
    use Idempotent;

    public function __construct(private readonly Onboarding $onboarding, private readonly AuditLogger $audit) {}

    public function handle(User $actor, string $employeeNumber, ?string $startDate, string $idempotencyKey): ?OnboardingCase
    {
        Gate::forUser($actor)->authorize('ONB.create');
        $employee = Employee::query()->where('employee_number', strtoupper(trim($employeeNumber)))->first() ?? Onboarding::fail('employee_number', 'employee');
        Gate::forUser($actor)->authorize('ONB.create', new SimulatedResource(['unit' => array_filter([(int) $employee->employments()->reorder()->orderByDesc('version')->value('unit_id')])]));

        $result = null;

        $this->once('onb.create.'.$idempotencyKey, function () use ($actor, $employee, $startDate, &$result) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($employee->status === 'active') {
                Onboarding::fail('employee_number', 'already_active');
            }

            $result = $this->onboarding->open($employee, ShiftRules::date($startDate, 'start_date'), null, null, $actor->getKey());
            $this->audit->record('onboarding.opened', actor: $actor, object: $result, critical: true, metadata: ['employee_id' => $employee->id]);
        });

        return $result;
    }
}
