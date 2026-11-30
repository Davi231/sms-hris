<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Parameters;
use App\Modules\Shift\Models\ShiftEntry;
use Illuminate\Support\Carbon;

/**
 * ATT-004: status dihitung menurut jadwal, tidak disimpan. Terlambat hanya ditandai (H.1: bukan potongan gaji). "Belum ada catatan" bukan alpa:
 * definisi absen belum diputuskan (TODO-DEC-02). Status "cuti" diisi dari LEV lewat AttendanceIntegrations.
 */
class AttendanceStatus
{
    public const ALL = ['off', 'leave', 'scheduled', 'not_yet', 'in_progress', 'present', 'late', 'incomplete', 'no_record', 'rejected'];

    public function __construct(private readonly Parameters $parameters) {}

    public function of(AttendanceRecord $record): string
    {
        return match (true) {
            $record->state === 'rejected' => 'rejected',
            $record->clock_in_at !== null && $record->clock_out_at !== null => $this->lateMinutes($record) > 0 ? 'late' : 'present',
            $record->clock_in_at !== null && now()->lte($this->deadline($record->scheduled_end, $record->work_date)) => 'in_progress',
            default => 'incomplete',
        };
    }

    /** Hari berjadwal yang belum (atau tidak) punya catatan. */
    public function ofShift(ShiftEntry $shift): string
    {
        return match (true) {
            $shift->kind !== 'shift' => 'off',
            now()->lt($shift->starts_at) => 'scheduled',
            now()->lte($this->deadline($shift->ends_at, $shift->work_date)) => 'not_yet',
            default => 'no_record',
        };
    }

    /** Menit keterlambatan setelah toleransi yang berlaku pada tanggal kerja. TODO-DEC-02: pembulatan. */
    public function lateMinutes(AttendanceRecord $record): int
    {
        if ($record->clock_in_at === null) {
            return 0;
        }

        $late = (int) floor($record->scheduled_start->diffInSeconds($record->clock_in_at, false) / 60);

        return max(0, $late - (int) $this->parameters->get('att.late_tolerance_minutes', $record->work_date));
    }

    /** Durasi kerja = keluar - masuk - istirahat terjadwal (H.1; istirahat sah belum diputuskan, TODO-DEC-02); null bila belum lengkap. */
    public function workedMinutes(AttendanceRecord $record): ?int
    {
        if ($record->clock_in_at === null || $record->clock_out_at === null) {
            return null;
        }

        return max(0, (int) floor($record->clock_in_at->diffInSeconds($record->clock_out_at, false) / 60) - $record->break_minutes);
    }

    /** Batas terakhir clock out. */
    public function deadline(Carbon $scheduledEnd, Carbon $workDate): Carbon
    {
        return $scheduledEnd->copy()->addMinutes((int) $this->parameters->get('att.clock_out_grace_minutes', $workDate)); // TODO-DEC-02
    }
}
