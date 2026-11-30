<?php

namespace App\Modules\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Parameters;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftRules;
use App\Modules\Shift\ShiftScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * ATT-004: gabungan jadwal terbit dan catatan absensi per karyawan per tanggal, dibatasi scope izin yang diminta. Catatan memakai jam jadwal yang
 * disalinnya, jadi revisi jadwal kemudian tidak mengubah hasil lama.
 */
class RecapReader
{
    public function __construct(private readonly ShiftScope $scope, private readonly AttendanceStatus $status, private readonly Parameters $parameters, private readonly AttendanceIntegrations $integrations) {}

    /** @param array{from?: string, to?: string} $filter @return array{from: string, to: string} */
    public function range(array $filter): array
    {
        $from = ShiftRules::date($filter['from'] ?? null, 'from');
        $to = ShiftRules::date($filter['to'] ?? null, 'to');
        $max = (int) $this->parameters->get('att.max_range_days'); // TODO-DEC-02

        if ($to < $from || Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= $max) {
            throw ValidationException::withMessages(['to' => __('att::att.errors.range', ['days' => $max])]);
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @param  array{from?: string, to?: string, site_id?: ?int, project_id?: ?int, employee_ids?: mixed}  $filter  employee_ids: daftar atau subkueri
     * @return array{days: list<array<string, mixed>>, employees: list<array<string, mixed>>}
     */
    public function rows(User $actor, array $filter, string $permission = 'ATT.view'): array
    {
        Gate::forUser($actor)->authorize($permission);
        ['from' => $from, 'to' => $to] = $this->range($filter);

        $constrain = fn ($query) => $this->scope->apply($query, $actor, $permission)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when((int) ($filter['site_id'] ?? 0) > 0, fn ($q) => $q->where('site_id', (int) $filter['site_id']))
            ->when((int) ($filter['project_id'] ?? 0) > 0, fn ($q) => $q->where('project_id', (int) $filter['project_id']))
            ->when(isset($filter['employee_ids']), fn ($q) => $q->whereIn('employee_id', $filter['employee_ids']));

        $shifts = $constrain(ShiftEntry::query())->where('state', 'published')->whereIn('kind', ['shift', 'off'])->with(['employee', 'site'])->get();
        $records = $constrain(AttendanceRecord::query())->with(['employee', 'site'])->get();
        // Tanggal yang catatannya ada di luar jangkauan tidak ditampilkan sebagai "belum ada catatan" (dan tidak disebut).
        $elsewhere = AttendanceRecord::query()->whereIn('employee_id', $shifts->pluck('employee_id')->unique())->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->whereNotIn('id', $records->pluck('id'))->get(['employee_id', 'work_date'])->map(fn (AttendanceRecord $r) => $this->slot($r))->flip();

        return $this->build($shifts->reject(fn (ShiftEntry $s) => $elsewhere->has($this->slot($s))), $records);
    }

    private function slot(AttendanceRecord|ShiftEntry $row): string
    {
        return $row->employee_id.':'.$row->work_date->toDateString();
    }

    /** Milik satu karyawan (portal Employee); pemanggil sudah memastikan kepemilikan. @return array{days: list<array<string, mixed>>, employees: list<array<string, mixed>>} */
    public function own(int $employeeId, string $from, string $to): array
    {
        $constrain = fn ($query) => $query->where('employee_id', $employeeId)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to);

        return $this->build(
            $constrain(ShiftEntry::query())->where('state', 'published')->whereIn('kind', ['shift', 'off'])->with(['employee', 'site'])->get(),
            $constrain(AttendanceRecord::query())->with(['employee', 'site'])->get(),
        );
    }

    /** @return array{days: list<array<string, mixed>>, employees: list<array<string, mixed>>} */
    private function build(Collection $shifts, Collection $records): array
    {
        [$shifts, $records] = [$shifts->keyBy(fn ($row) => $this->slot($row)), $records->keyBy(fn ($row) => $this->slot($row))];

        $all = $shifts->values()->merge($records->values());
        $leave = $all->isEmpty() ? collect() : $this->integrations->leaveDays($all->pluck('employee_id')->unique()->values(), $all->min('work_date')->toDateString(), $all->max('work_date')->toDateString());

        $days = $shifts->keys()->merge($records->keys())->unique()->map(function (string $slot) use ($shifts, $records, $leave) {
            [$shift, $record] = [$shifts->get($slot), $records->get($slot)];
            $source = $record ?? $shift;

            return [
                'employee_id' => $source->employee_id, 'employee' => $source->employee, 'site' => $source->site, 'date' => $source->work_date->toDateString(), 'shift' => $shift, 'record' => $record,
                // LEV-004: hari berjadwal tanpa catatan yang cutinya disetujui = cuti.
                'status' => $record ? $this->status->of($record) : ($shift->kind === 'shift' && $leave->has($slot) ? 'leave' : $this->status->ofShift($shift)),
                'late' => $record ? $this->status->lateMinutes($record) : 0, 'worked' => $record ? $this->status->workedMinutes($record) : null,
            ];
        })->sortBy([fn (array $a, array $b) => [$a['employee']->full_name, $a['employee_id'], $a['date']] <=> [$b['employee']->full_name, $b['employee_id'], $b['date']]])->values();

        $employees = $days->groupBy('employee_id')->map(fn (Collection $own) => [
            'employee' => $own->first()['employee'], 'totals' => $own->countBy('status')->all(), 'late_minutes' => (int) $own->where('status', '!=', 'rejected')->sum('late'),
            'worked_minutes' => (int) $own->where('status', '!=', 'rejected')->sum('worked'),
        ])->values();

        return ['days' => $days->all(), 'employees' => $employees->all()];
    }
}
