<?php

namespace App\Modules\Leave;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\ShiftReader;
use Illuminate\Support\Carbon;

/**
 * Tanggal yang dihitung sebagai cuti (keputusan pemilik proyek 2026-11-28, TODO-DEC-02): semua tanggal dalam rentang, kecuali yang terjadwal
 * libur dan tanggal libur kalender (semua site, atau site penempatan pada tanggal itu). Dihitung saat diajukan dan disimpan.
 */
class LeaveDays
{
    public function __construct(private readonly ShiftReader $shifts) {}

    /** @return list<string> */
    public function count(int $employeeId, string $from, string $to): array
    {
        $off = $this->shifts->between($employeeId, $from, $to)->where('kind', 'off')->map(fn ($entry) => $entry->work_date->toDateString())->flip();
        $placements = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employeeId)->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get();
        $holidays = ShiftCalendarException::query()->where('status', 'active')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get();
        $dates = [];

        for ($day = Carbon::parse($from); $day->toDateString() <= $to; $day->addDay()) {
            $date = $day->toDateString();
            $sites = $placements->filter(fn (Assignment $a) => $a->start_date->toDateString() <= $date && $a->end_date->toDateString() >= $date)->pluck('site_id');
            $holiday = $holidays->contains(fn (ShiftCalendarException $x) => $x->date->toDateString() === $date && ($x->site_id === null || $sites->contains($x->site_id)));

            if (! $off->has($date) && ! $holiday) {
                $dates[] = $date;
            }
        }

        return $dates;
    }
}
