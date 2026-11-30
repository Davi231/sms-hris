<?php

namespace App\Modules\Work\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Work\Models\WorkReport;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/** WF-WRK: status laporan mengikuti keputusan, di dalam transaksi keputusan. Pemilik laporan tidak memutuskan laporannya sendiri. */
class ApplyWorkOutcome
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->report($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $report = $this->report($event->request);

        if ($report === null) {
            return;
        }

        $decider = $event->request->finalized_by;

        if ($event->outcome === 'approved' && $report->employee->user_id !== null && $report->employee->user_id === $decider) {
            throw ValidationException::withMessages(['report' => __('wrk::wrk.errors.own')]);
        }

        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $note = $note === null ? null : mb_substr($note, 0, 500);
        // Pembatalan permintaan mengembalikan laporan menjadi draf yang dapat direvisi.
        $status = $event->outcome === 'cancelled' ? 'returned' : $event->outcome;
        $decision = ['decided_by' => $decider, 'decided_at' => now(), 'decision_note' => $note];
        $report->current()->update(['status' => $status] + $decision);
        $report->update(['status' => $status] + $decision);
        $this->audit->record('work.report.'.$status, actor: $decider, object: $report, critical: true, version: $report->revision, metadata: ['note' => $note]);
    }

    /** Urutan kunci sama dengan aksi karyawan: baris karyawan (induk) dulu, baru laporan. */
    private function report(ApprovalRequest $approval): ?WorkReport
    {
        if ($approval->subject_type !== WorkReport::class) {
            return null;
        }

        Employee::query()->whereIn('id', WorkReport::query()->whereKey($approval->subject_id)->select('employee_id'))->lockForUpdate()->get();

        return WorkReport::query()->lockForUpdate()->find($approval->subject_id);
    }
}
