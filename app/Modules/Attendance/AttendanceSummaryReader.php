<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Leave\LeaveReader;

/**
 * Pintu baca untuk KPI: ringkasan hari kerja berjadwal satu karyawan. Hari cuti yang disetujui tidak dihitung. `pending` = hal yang masih
 * menunggu keputusan (catatan belum selesai atau perlu review, koreksi dan cuti yang diajukan); selama ada, angkanya belum final. TODO-DEC-02
 */
class AttendanceSummaryReader
{
    public function __construct(private readonly RecapReader $recap, private readonly LeaveReader $leave) {}

    /** @return array{present: int, late: int, absent: int, pending: int} absent = berjadwal tanpa catatan, atau catatannya ditolak */
    public function summary(int $employeeId, string $from, string $to): array
    {
        $onLeave = $this->leave->approved([$employeeId], $from, $to)->pluck('date')->flip();
        $days = collect($this->recap->own($employeeId, $from, $to)['days'])->reject(fn (array $day) => $onLeave->has($day['date']) || $day['status'] === 'off');
        $unsettled = fn (array $day) => in_array($day['status'], ['incomplete', 'in_progress', 'scheduled', 'not_yet'], true)
            || ($day['record'] !== null && $day['record']->state !== 'rejected' && $day['record']->needs_review);
        $settled = $days->reject($unsettled)->countBy('status');

        $corrections = AttendanceCorrection::query()->where('employee_id', $employeeId)->whereIn('status', ['in_review', 'returned'])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->count();

        return [
            'present' => $settled->get('present', 0), 'late' => $settled->get('late', 0), 'absent' => $settled->get('no_record', 0) + $settled->get('rejected', 0),
            'pending' => $days->filter($unsettled)->count() + $corrections + $this->leave->pending($employeeId, $from, $to),
        ];
    }
}
