<?php

namespace App\Modules\Overtime;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Shift\ShiftReader;
use Illuminate\Support\Carbon;

/**
 * OVT-003: jam lembur nyata = waktu hadir DI LUAR jam shift. Dihitung (`counted`) hanya bagian di dalam rencana; `excess` = sisa potongan
 * yang menyambung dengan rencana (datang lebih awal untuk shift biasa tidak dianggap kelebihan). Keputusan pemilik proyek 2026-11-29; tanpa
 * pembulatan (TODO-DEC-04).
 */
class OvertimeCalculator
{
    public function __construct(private readonly ShiftReader $shifts) {}

    /** @return array{start: Carbon, end: Carbon, counted: int, excess: int}|null null = absensi tidak mencakup lembur itu */
    public function fromAttendance(OvertimeRequest $request): ?array
    {
        $records = $this->records($request);
        $blocks = $this->shiftBlocks($request, $records);
        $result = null;

        foreach ($records->filter(fn (AttendanceRecord $r) => $r->clock_in_at !== null && $r->clock_out_at !== null) as $record) {
            ['counted' => $counted, 'excess' => $excess] = $this->measure($request, $record->clock_in_at, $record->clock_out_at, $blocks);

            if ($counted === 0) {
                continue;
            }

            $result = [
                'start' => $result === null ? $record->clock_in_at : $result['start']->min($record->clock_in_at),
                'end' => $result === null ? $record->clock_out_at : $result['end']->max($record->clock_out_at),
                'counted' => ($result['counted'] ?? 0) + $counted, 'excess' => ($result['excess'] ?? 0) + $excess,
            ];
        }

        return $result;
    }

    /** Versi jadwal yang menentukan jam shift saat menghitung (untuk jejak audit). @return list<int> */
    public function shiftVersions(OvertimeRequest $request): array
    {
        $ids = $this->shifts->between($request->employee_id, $request->work_date->copy()->subDay()->toDateString(), $request->work_date->copy()->addDay()->toDateString())
            ->where('kind', 'shift')->mapWithKeys(fn ($s) => [$s->work_date->toDateString() => $s->id]);

        foreach ($this->records($request) as $record) {
            $ids[$record->work_date->toDateString()] = $record->shift_entry_id;
        }

        return $ids->sortKeys()->values()->map(fn ($id) => (int) $id)->all();
    }

    /** Ada absensi pada tanggal kerja itu (dipakai menandai isian manual yang bertentangan). */
    public function hasRecordOnDate(OvertimeRequest $request): bool
    {
        return $this->records($request)->contains(fn (AttendanceRecord $r) => $r->work_date->toDateString() === $request->work_date->toDateString() && $r->clock_in_at !== null);
    }

    /** @return array{counted: int, excess: int} untuk jam yang diisi sendiri */
    public function fromTimes(OvertimeRequest $request, Carbon $start, Carbon $end): array
    {
        return $this->measure($request, $start, $end, $this->shiftBlocks($request, $this->records($request)));
    }

    private function records(OvertimeRequest $request)
    {
        return AttendanceRecord::query()->where('employee_id', $request->employee_id)->where('state', '!=', 'rejected')
            ->whereDate('work_date', '>=', $request->work_date->copy()->subDay())->whereDate('work_date', '<=', $request->work_date->copy()->addDay())->orderBy('work_date')->get();
    }

    /** Jam shift sekitar tanggal itu; catatan absensi menyimpan jadwal yang berlaku saat kejadian. @return list<array{0: int, 1: int}> */
    private function shiftBlocks(OvertimeRequest $request, $records): array
    {
        $blocks = $this->shifts->between($request->employee_id, $request->work_date->copy()->subDay()->toDateString(), $request->work_date->copy()->addDay()->toDateString())
            ->where('kind', 'shift')->mapWithKeys(fn ($s) => [$s->work_date->toDateString() => [$s->starts_at->getTimestamp(), $s->ends_at->getTimestamp()]]);

        foreach ($records as $record) {
            $blocks[$record->work_date->toDateString()] = [$record->scheduled_start->getTimestamp(), $record->scheduled_end->getTimestamp()];
        }

        return $blocks->sortBy(fn (array $b) => $b[0])->values()->all();
    }

    /** @param list<array{0: int, 1: int}> $blocks @return array{counted: int, excess: int} */
    private function measure(OvertimeRequest $request, Carbon $start, Carbon $end, array $blocks): array
    {
        $segments = [[$start->getTimestamp(), $end->getTimestamp()]];

        foreach ($blocks as [$from, $to]) {
            $next = [];

            foreach ($segments as [$a, $b]) {
                if ($a < min($b, $from)) {
                    $next[] = [$a, min($b, $from)];
                }

                if (max($a, $to) < $b) {
                    $next[] = [max($a, $to), $b];
                }
            }

            $segments = $next;
        }

        [$planFrom, $planTo] = [$request->planned_start->getTimestamp(), $request->planned_end->getTimestamp()];
        $counted = $excess = 0;

        foreach ($segments as [$a, $b]) {
            $inside = max(0, min($b, $planTo) - max($a, $planFrom));
            $counted += $inside;

            if ($a <= $planTo && $b >= $planFrom) {
                $excess += ($b - $a) - $inside;
            }
        }

        return ['counted' => intdiv($counted, 60), 'excess' => intdiv($excess, 60)];
    }
}
