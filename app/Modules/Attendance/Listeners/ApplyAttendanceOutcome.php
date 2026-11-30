<?php

namespace App\Modules\Attendance\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Attendance\AttendanceIntegrations;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftReader;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Hasil approval koreksi, di dalam transaksi keputusan. Disetujui: harus ada shift terbit pada tanggal itu (BR-ATT); jam yang diminta diterapkan,
 * bukti lama tetap ada, dan kejadian koreksi ditambahkan. Gagal = keputusan dibatalkan.
 */
class ApplyAttendanceOutcome
{
    public function __construct(private readonly ShiftReader $shifts, private readonly AttendanceIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->correction($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $correction = $this->correction($event->request);

        if ($correction === null) {
            return;
        }

        if ($event->outcome !== 'approved') {
            $correction->update(['status' => $event->outcome]);

            return;
        }

        $employee = Employee::query()->lockForUpdate()->find($correction->employee_id);
        $decider = $event->request->finalized_by;

        // Aturan 4: juga bila diajukan orang lain, seseorang tidak mengesahkan absensinya sendiri.
        if ($employee?->user_id !== null && $employee->user_id === $decider) {
            throw ValidationException::withMessages(['correction' => __('att::att.errors.own_correction')]);
        }
        $date = $correction->work_date->toDateString();
        if ($this->integrations->onLeave($correction->employee_id, $date)) {
            throw ValidationException::withMessages(['correction' => __('att::att.errors.on_leave')]);
        }

        $record = AttendanceRecord::query()->where('employee_id', $correction->employee_id)->whereDate('work_date', $date)->lockForUpdate()->first();

        if ($record === null) {
            $shift = $this->shifts->on($correction->employee_id, $date);

            if ($shift?->kind !== 'shift') {
                throw ValidationException::withMessages(['correction' => __('att::att.errors.no_shift')]);
            }

            $record = new AttendanceRecord([
                'employee_id' => $shift->employee_id, 'assignment_id' => $shift->assignment_id, 'project_id' => $shift->project_id, 'site_id' => $shift->site_id, 'work_date' => $date,
                'shift_entry_id' => $shift->id, 'shift_code' => $shift->shift_code, 'timezone' => $shift->timezone, 'scheduled_start' => $shift->starts_at, 'scheduled_end' => $shift->ends_at,
                'break_minutes' => $shift->break_minutes, 'source' => 'correction',
            ]);
        }

        $in = $correction->requested_in_at ?? $record->clock_in_at;
        $out = $correction->requested_out_at ?? $record->clock_out_at;

        if ($in === null || ($out !== null && $out->lte($in))) {
            throw ValidationException::withMessages(['correction' => __('att::att.errors.'.($in === null ? 'need_in' : 'order'))]);
        }

        $record->fill(['clock_in_at' => $in, 'clock_out_at' => $out, 'state' => $out === null ? 'open' : 'validated', 'exceptions' => [], 'needs_review' => false,
            'reviewed_by' => $decider, 'reviewed_at' => now()])->save();

        foreach (['in' => $correction->requested_in_at, 'out' => $correction->requested_out_at] as $type => $at) {
            if ($at !== null) {
                $record->events()->create(['type' => $type, 'occurred_at' => $at, 'source' => 'correction', 'correction_id' => $correction->id, 'actor_id' => $decider]);
            }
        }

        $correction->update(['status' => 'approved', 'record_id' => $record->id, 'approved_by' => $decider, 'approved_at' => now()]);
        $this->audit->record('attendance.correction.approved', actor: $decider, object: $correction, critical: true, version: $correction->version);
    }

    private function correction(ApprovalRequest $request): ?AttendanceCorrection
    {
        return $request->subject_type === AttendanceCorrection::class ? AttendanceCorrection::query()->lockForUpdate()->find($request->subject_id) : null;
    }
}
