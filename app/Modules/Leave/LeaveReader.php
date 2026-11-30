<?php

namespace App\Modules\Leave;

use App\Modules\Leave\Models\LeaveRequestDay;
use Illuminate\Support\Collection;

/** LEV-004 pintu baca untuk ATT, SHF, dan PAY: hanya tanggal cuti yang DISETUJUI. */
class LeaveReader
{
    /**
     * @param  list<int>|iterable<int>  $employeeIds
     * @return Collection<int, array{employee_id: int, date: string, request_id: int, type: string, paid: bool}>
     */
    public function approved(iterable $employeeIds, string $from, string $to): Collection
    {
        return LeaveRequestDay::query()->join('leave_requests', 'leave_requests.id', '=', 'leave_request_days.request_id')->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->where('leave_requests.status', 'approved')->whereNotNull('leave_request_days.active_key')->whereIn('leave_request_days.employee_id', collect($employeeIds)->all())
            ->whereDate('leave_request_days.date', '>=', $from)->whereDate('leave_request_days.date', '<=', $to)->orderBy('leave_request_days.date')
            ->get(['leave_request_days.employee_id', 'leave_request_days.date', 'leave_request_days.request_id', 'leave_types.code', 'leave_types.is_paid'])
            ->map(fn (LeaveRequestDay $d) => ['employee_id' => $d->employee_id, 'date' => $d->date->toDateString(), 'request_id' => $d->request_id, 'type' => $d->getAttribute('code'), 'paid' => (bool) $d->getAttribute('is_paid')]);
    }

    /** Jumlah hari cuti pada rentang itu yang permintaannya masih menunggu keputusan. */
    public function pending(int $employeeId, string $from, string $to): int
    {
        return LeaveRequestDay::query()->join('leave_requests', 'leave_requests.id', '=', 'leave_request_days.request_id')->where('leave_requests.status', 'in_review')
            ->where('leave_request_days.employee_id', $employeeId)->whereDate('leave_request_days.date', '>=', $from)->whereDate('leave_request_days.date', '<=', $to)->count();
    }
}
