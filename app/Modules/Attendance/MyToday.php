<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\Models\Employee;
use App\Support\Locale\DateText;

/** Keadaan absensi karyawan saat ini untuk halaman absensi dan kartu beranda: tindakan yang tersedia dan alasannya bila tidak ada. */
class MyToday
{
    public function __construct(private readonly ShiftWindow $windows, private readonly PolicyReader $policies, private readonly AttendanceStatus $status) {}

    /** @return array{action: ?string, shift: ?object, record: ?AttendanceRecord, selfie: bool, message: ?string, status: ?string} */
    public function for(Employee $employee): array
    {
        ['record' => $open] = $this->windows->forClockOut($employee);
        ['shift' => $shift, 'reason' => $reason, 'params' => $params] = $this->windows->forClockIn($employee);

        // Shift yang lupa di-clock out dan sudah selesai tidak menghalangi shift berikutnya; ia diperbaiki lewat koreksi.
        if ($open !== null && ($shift === null || now()->lte($open->scheduled_end))) {
            $open->load('site');

            return ['action' => 'out', 'shift' => null, 'record' => $open, 'selfie' => $this->policies->selfieRequired($open->site_id, $open->work_date->toDateString()), 'message' => null, 'status' => $this->status->of($open)];
        }

        if ($shift !== null) {
            $shift->loadMissing('site');

            return ['action' => 'in', 'shift' => $shift, 'record' => null, 'selfie' => $this->policies->selfieRequired($shift->site_id, $shift->work_date->toDateString()), 'message' => null, 'status' => null];
        }

        $last = AttendanceRecord::query()->where('employee_id', $employee->id)->with('site')->orderByDesc('work_date')->first();
        $today = $last !== null && $last->work_date->toDateString() === now($last->timezone)->toDateString() ? $last : null;

        return ['action' => null, 'shift' => null, 'record' => $today, 'selfie' => false, 'message' => __('att::att.errors.'.$reason, $params), 'status' => $today ? $this->status->of($today) : null];
    }

    public static function time(AttendanceRecord $record, string $column): ?string
    {
        return $record->{$column} ? DateText::clock($record->{$column}->copy()->setTimezone($record->timezone)) : null;
    }
}
