<?php

namespace App\Modules\Overtime\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveReader;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/** OVT-002 persetujuan rencana, di dalam transaksi keputusan. Pemilik tidak menyetujui lemburnya sendiri; hari yang kemudian jadi cuti ditolak. */
class ApplyOvertimeOutcome
{
    public function __construct(private readonly LeaveReader $leave, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->request($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $overtime = $this->request($event->request);

        if ($overtime === null) {
            return;
        }

        $employee = Employee::query()->lockForUpdate()->find($overtime->employee_id);
        $decider = $event->request->finalized_by;
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $note = $note === null ? null : mb_substr($note, 0, 500);

        if ($event->outcome !== 'approved') {
            $overtime->update(['status' => $event->outcome, 'decision_note' => $note]
                + ($event->outcome === 'cancelled' ? ['cancelled_by' => $decider, 'cancelled_at' => now(), 'cancel_reason' => $note] : []));

            return;
        }

        if ($employee?->user_id !== null && $employee->user_id === $decider) {
            throw ValidationException::withMessages(['request' => __('ovt::ovt.errors.own')]);
        }

        $date = $overtime->work_date->toDateString();

        if ($this->leave->approved([$overtime->employee_id], $date, $date)->isNotEmpty()) {
            throw ValidationException::withMessages(['request' => __('ovt::ovt.errors.on_leave')]);
        }

        $overtime->update(['status' => 'approved', 'approved_by' => $decider, 'approved_at' => now(), 'decision_note' => $note]);
        $this->audit->record('overtime.request.approved', actor: $decider, object: $overtime, critical: true, version: $overtime->version, metadata: ['minutes' => $overtime->planned_minutes]);
    }

    /**
     * Urutan kunci sama dengan semua Action lembur: baris karyawan dulu, baru baris lembur. Terbalik berarti deadlock di MySQL saat karyawan
     * itu mengajukan lembur lain bersamaan.
     */
    private function request(ApprovalRequest $approval): ?OvertimeRequest
    {
        if ($approval->subject_type !== OvertimeRequest::class) {
            return null;
        }

        Employee::query()->whereIn('id', OvertimeRequest::query()->whereKey($approval->subject_id)->select('employee_id'))->lockForUpdate()->get();

        return OvertimeRequest::query()->lockForUpdate()->find($approval->subject_id);
    }
}
