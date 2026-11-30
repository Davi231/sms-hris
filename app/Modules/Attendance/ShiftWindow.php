<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftReader;
use App\Support\Locale\DateText;

/**
 * Shift terbit mana yang boleh di-clock sekarang. Clock in dibuka `att.clock_in_open_minutes` sebelum mulai sampai shift selesai; clock out sampai
 * `att.clock_out_grace_minutes` sesudahnya (keputusan pemilik proyek 2026-11-28, TODO-DEC-02). Tanggal kerja = tanggal jadwal dimulai.
 */
class ShiftWindow
{
    public function __construct(private readonly ShiftReader $shifts, private readonly Parameters $parameters, private readonly AttendanceStatus $status, private readonly AttendanceIntegrations $integrations) {}

    /** @return array{shift: ?ShiftEntry, reason: ?string, params: array<string, string>} alasan = kunci att::att.errors.* */
    public function forClockIn(Employee $employee): array
    {
        $now = now();
        $open = (int) $this->parameters->get('att.clock_in_open_minutes'); // TODO-DEC-02
        $range = [$now->copy()->subDays(2)->toDateString(), $now->copy()->addDays(2)->toDateString()];
        $onLeave = $this->integrations->leaveDays([$employee->id], ...$range);
        $all = $this->shifts->between($employee->id, ...$range);
        $nearby = $all->reject(fn (ShiftEntry $s) => $onLeave->has($employee->id.':'.$s->work_date->toDateString()));
        $inWindow = $nearby->filter(fn (ShiftEntry $s) => $s->kind === 'shift' && $now->gte($s->starts_at->copy()->subMinutes($open)) && $now->lte($s->ends_at));
        $recorded = AttendanceRecord::query()->where('employee_id', $employee->id)->whereIn('work_date', $inWindow->map(fn (ShiftEntry $s) => $s->work_date)->values())->get()
            ->map(fn (AttendanceRecord $r) => $r->work_date->toDateString());
        $free = $inWindow->reject(fn (ShiftEntry $s) => $recorded->contains($s->work_date->toDateString()));

        if ($free->isNotEmpty()) {
            return ['shift' => $free->sortBy(fn (ShiftEntry $s) => abs($now->diffInSeconds($s->starts_at)))->first(), 'reason' => null, 'params' => []];
        }

        if ($inWindow->isNotEmpty()) {
            return $this->none('already_clocked');
        }

        $today = $nearby->first(fn (ShiftEntry $s) => $s->work_date->toDateString() === now($s->timezone)->toDateString());

        if ($onLeave->has($employee->id.':'.$now->copy()->setTimezone(config('hris.business_timezone'))->toDateString())) {
            return $this->none('on_leave');
        }

        return match (true) {
            $today === null => $this->none('no_schedule'),
            $today->kind === 'off' => $this->none('day_off'),
            $now->lt($today->starts_at) => $this->none('too_early', ['time' => DateText::clock($today->localStart()->subMinutes($open))]),
            default => $this->none('shift_over'),
        };
    }

    /** @return array{record: ?AttendanceRecord, reason: ?string} */
    public function forClockOut(Employee $employee): array
    {
        $open = AttendanceRecord::query()->where('employee_id', $employee->id)->where('state', 'open')->whereNotNull('clock_in_at')->whereNull('clock_out_at')->orderByDesc('clock_in_at')->get();
        $current = $open->first(fn (AttendanceRecord $r) => now()->lte($this->status->deadline($r->scheduled_end, $r->work_date)));

        return ['record' => $current, 'reason' => $current !== null ? null : ($open->isEmpty() ? 'not_clocked_in' : 'forgot_out')];
    }

    /** @param array<string, string> $params @return array{shift: null, reason: string, params: array<string, string>} */
    private function none(string $reason, array $params = []): array
    {
        return ['shift' => null, 'reason' => $reason, 'params' => $params];
    }
}
