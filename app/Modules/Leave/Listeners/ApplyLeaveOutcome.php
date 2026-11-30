<?php

namespace App\Modules\Leave\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveRequestDay;
use App\Support\Audit\AuditLogger;
use App\Support\Locale\DateText;
use Illuminate\Validation\ValidationException;

/**
 * LEV-003, di dalam transaksi keputusan: disetujui = cadangan menjadi terpakai (sekali), selain itu cadangan dikembalikan dan tanggalnya bebas.
 * Pemilik cuti tidak memutuskan cutinya sendiri; hari yang ternyata sudah berabsensi membatalkan persetujuan.
 */
class ApplyLeaveOutcome
{
    public function __construct(private readonly LeaveLedger $ledger, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->request($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $leave = $this->request($event->request);

        if ($leave === null) {
            return;
        }

        $employee = Employee::query()->lockForUpdate()->find($leave->employee_id);
        $decider = $event->request->finalized_by;
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $note = $note === null ? null : mb_substr($note, 0, 500);

        if ($event->outcome !== 'approved') {
            $this->ledger->move($leave, 'release', $decider, $note);
            LeaveRequestDay::query()->where('request_id', $leave->id)->update(['active_key' => null]);
            $leave->update(['status' => $event->outcome, 'decision_note' => $note]
                + ($event->outcome === 'cancelled' ? ['cancelled_by' => $decider, 'cancelled_at' => now(), 'cancel_reason' => $note] : []));

            return;
        }

        if ($employee?->user_id !== null && $employee->user_id === $decider) {
            throw ValidationException::withMessages(['request' => __('lev::lev.errors.own_leave')]);
        }

        $dates = $leave->dates()->get()->map(fn (LeaveRequestDay $d) => $d->date->toDateString());
        $worked = AttendanceRecord::query()->where('employee_id', $leave->employee_id)->where('state', '!=', 'rejected')->whereDate('work_date', '>=', $leave->start_date)->whereDate('work_date', '<=', $leave->end_date)->get()
            ->first(fn (AttendanceRecord $r) => $dates->contains($r->work_date->toDateString()));

        if ($worked !== null) {
            throw ValidationException::withMessages(['request' => __('lev::lev.errors.worked', ['date' => DateText::date($worked->work_date)])]);
        }

        $leave->update(['status' => 'approved', 'approved_by' => $decider, 'approved_at' => now(), 'decision_note' => $note]);
        $this->ledger->move($leave, 'use', $decider);
        $this->audit->record('leave.request.approved', actor: $decider, object: $leave, critical: true, version: $leave->version, metadata: ['days' => $leave->days]);
    }

    private function request(ApprovalRequest $approval): ?LeaveRequest
    {
        return $approval->subject_type === LeaveRequest::class ? LeaveRequest::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
