<?php

namespace App\Modules\Overtime;

use App\Modules\Overtime\Models\OvertimeRequest;
use Illuminate\Support\Collection;

/** OVT-004 pintu baca untuk PAY, KPI, dan laporan: hanya jam TERVERIFIKASI (termasuk yang sudah diekspor). */
class OvertimeReader
{
    /**
     * @param  iterable<int>  $employeeIds
     * @return Collection<int, array{employee_id: int, date: string, minutes: int, request_id: int, exported: bool}>
     */
    public function verified(iterable $employeeIds, string $from, string $to): Collection
    {
        return OvertimeRequest::query()->whereIn('employee_id', collect($employeeIds)->all())->whereIn('status', ['verified', 'exported'])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->orderBy('work_date')->orderBy('id')->get()
            ->map(fn (OvertimeRequest $r) => ['employee_id' => $r->employee_id, 'date' => $r->work_date->toDateString(), 'minutes' => (int) $r->verified_minutes, 'request_id' => $r->id, 'exported' => $r->export_id !== null]);
    }
}
