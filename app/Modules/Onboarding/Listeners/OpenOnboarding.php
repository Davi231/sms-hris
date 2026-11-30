<?php

namespace App\Modules\Onboarding\Listeners;

use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Onboarding;
use App\Modules\Recruitment\Events\CandidateHired;
use App\Support\Audit\AuditLogger;

/** ONB-001: perekrutan membuka onboarding di dalam transaksi yang sama. */
class OpenOnboarding
{
    public function __construct(private readonly Onboarding $onboarding, private readonly AuditLogger $audit) {}

    public function handle(CandidateHired $event): void
    {
        $case = $this->onboarding->open(Employee::query()->findOrFail($event->employeeId), $event->startDate, $event->serviceTypeId, $event->applicationId, $event->actorId);
        $this->audit->record('onboarding.opened', actor: $event->actorId, object: $case, critical: true, metadata: ['employee_id' => $event->employeeId]);
    }
}
