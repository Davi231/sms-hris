<?php

namespace App\Modules\Kpi\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use App\Support\Audit\AuditLogger;

/**
 * WF-KPI Review -> Final, di dalam transaksi keputusan. Selain pengaju, yang dinilai dan yang mengisi target, nilai manual, atau ubah skor
 * tidak boleh menyetujui. Final hanya bila data sumber masih sama dengan yang diajukan.
 */
class ApplyKpiOutcome
{
    public function __construct(private readonly KpiCalculator $calculator, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->assessment($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $assessment = $this->assessment($event->request);

        if ($assessment === null) {
            return;
        }

        $result = KpiResult::query()->where('assessment_id', $assessment->id)->where('revision', $assessment->revision)->lockForUpdate()->firstOrFail();
        $decider = $event->request->finalized_by;

        if ($event->outcome === 'approved') {
            $authors = collect($result->lines)->flatMap(fn (array $line) => [$line['target_by'] ?? null, $line['manual']['by'] ?? null, $line['override']['by'] ?? null])->filter();

            if ($assessment->employee->user_id !== null && $assessment->employee->user_id === $decider) {
                KpiRules::fail('assessment', 'own');
            }

            if ($authors->contains($decider)) {
                KpiRules::fail('assessment', 'author');
            }

            $fresh = $this->calculator->build($assessment);

            if (KpiCalculator::fingerprint($fresh['lines'], $fresh['total']) !== KpiCalculator::fingerprint($result->lines, $result->total)) {
                KpiRules::fail('assessment', 'sources_changed');
            }
        }

        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $note = $note === null ? null : mb_substr($note, 0, 500);
        $decision = ['decided_by' => $decider, 'decided_at' => now(), 'decision_note' => $note];
        $status = $event->outcome === 'approved' ? 'final' : 'returned'; // ditolak atau dibatalkan: diperbaiki lalu diajukan lagi sebagai revisi baru
        $result->update(['status' => $status, 'locked_at' => now()] + $decision);
        $assessment->update(['status' => $status] + $decision);
        $this->audit->record('kpi.result.'.($event->outcome === 'approved' ? 'final' : ($event->outcome === 'rejected' ? 'rejected' : 'returned')), actor: $decider, object: $assessment,
            critical: true, version: $assessment->revision, metadata: ['note' => $note]);
    }

    /** Urutan kunci sama dengan aksi lain: baris karyawan (induk) dulu, baru penilaian. */
    private function assessment(ApprovalRequest $approval): ?KpiAssessment
    {
        if ($approval->subject_type !== KpiAssessment::class) {
            return null;
        }

        Employee::query()->whereIn('id', KpiAssessment::query()->whereKey($approval->subject_id)->select('employee_id'))->lockForUpdate()->get();

        return KpiAssessment::query()->lockForUpdate()->find($approval->subject_id);
    }
}
