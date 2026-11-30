<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** WF-KPI Calculate -> Review: hanya bila periode selesai, semua indikator lengkap, dan data sumber masih sama dengan perhitungan (EX-KPI). */
class SubmitKpi
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly KpiCalculator $calculator, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiAssessment $assessment, string $idempotencyKey, ?string $expectedVersion = null): ?KpiAssessment
    {
        Gate::forUser($actor)->authorize('KPI.submit', $assessment);

        $result = null;

        $this->once('kpi.submit.'.$idempotencyKey, function () use ($actor, $assessment, $idempotencyKey, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment);
            $this->access->assertVersion($expectedVersion, $locked);
            $row = $locked->getAttribute('status') === 'calculated' ? $locked->latestResult() : null;

            if ($row?->status !== 'draft') {
                KpiRules::fail('assessment', 'not_calculated');
            }

            if ($locked->period_end->toDateString() >= BusinessDate::today()) {
                KpiRules::fail('assessment', 'period_open');
            }

            if ($row->total === null) {
                KpiRules::fail('assessment', 'incomplete');
            }

            $fresh = $this->calculator->build($locked);

            if (KpiCalculator::fingerprint($fresh['lines'], $fresh['total']) !== KpiCalculator::fingerprint($row->lines, $row->total)) {
                KpiRules::fail('assessment', 'stale_calculation');
            }

            $row->update(['status' => 'submitted', 'submitted_by' => $actor->getKey(), 'submitted_at' => now()]);
            $locked->update(['submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null, 'last_edited_by' => $actor->getKey()]);
            $label = $locked->number().' · '.$locked->employee->employee_number.' · '.$locked->period; // tanpa skor
            $this->engine->submit($locked, 'kpi.result', $actor, $label, 'kpi.engine.'.$idempotencyKey);
            $this->audit->record('kpi.result.submitted', actor: $actor, object: $locked, critical: true, version: $row->revision);

            $result = $locked->fresh();
        });

        return $result;
    }
}
