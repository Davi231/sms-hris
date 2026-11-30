<?php

namespace App\Support\Portal;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\MyToday;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveReader;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftReader;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Isi beranda portal Employee (data lintas modul, hanya milik sendiri). Kartu tanpa izin tidak disiapkan; data yang belum ada = null, bukan nol.
 * Dasbor lengkap menyusul di ESS/DASH.
 */
class EmployeeHome
{
    private const LOOK_AHEAD_DAYS = 60;

    public function __construct(private readonly ShiftReader $shifts, private readonly LeaveReader $leave, private readonly MyToday $today) {}

    /** @return array{employee: ?Employee, name: string, initials: string, affiliation: ?string, attendance: ?array<string, mixed>, schedule: ?array{next: ?ShiftEntry}, notices: list<array{title: string, body: string, icon: string}>} */
    public function for(User $user): array
    {
        $employee = Employee::query()->where('user_id', $user->getKey())->first();
        $fullName = $employee?->full_name ?? $user->name;
        $own = new SimulatedResource(['owner_user_id' => $user->getKey()]);
        $allowed = fn (string $permission) => Gate::forUser($user)->allows($permission, $own);

        return [
            'employee' => $employee,
            'name' => Str::of($fullName)->trim()->before(' ')->toString(),
            'initials' => Str::of($fullName)->squish()->explode(' ')->take(2)->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))->implode(''),
            'affiliation' => $employee ? $this->affiliation($employee) : null,
            'attendance' => $employee && $allowed('ATT.view') ? $this->attendance($employee) + ['action' => $allowed('ATT.submit') ? $this->today->for($employee)['action'] : null] : null,
            'schedule' => $employee && $allowed('SHF.view') ? ['next' => $this->nextShift($employee)] : null,
            'notices' => InboxMessage::query()->where('recipient_id', $user->getKey())->whereNull('read_at')->orderByDesc('id')->limit(3)->get()->map(fn (InboxMessage $m) => $m->render(app()->getLocale()))->all(),
        ];
    }

    /** Kelompok layanan dan site penempatan yang berjalan hari ini. */
    private function affiliation(Employee $employee): ?string
    {
        $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering(BusinessDate::today())->with(['project.serviceType', 'site'])->orderBy('id')->first();

        return $placement ? __('pro::pro.groups.'.$placement->project->serviceType->service_group).' · '.$placement->site->name : null;
    }

    /**
     * Bulan berjalan. Hari kerja = hari dengan clock in yang tidak ditolak. Persentase = hari berjadwal yang dihadiri dibagi hari berjadwal sampai
     * hari ini, tanpa hari cuti; hari ini baru dihitung bila sudah clock in atau shift-nya selesai. Definisi sementara, belum diputuskan client (TODO-DEC-02).
     *
     * @return array{present: int, scheduled: int, attended: int, rate: ?int, shift_today: ?ShiftEntry}
     */
    private function attendance(Employee $employee): array
    {
        [$start, $today] = [BusinessDate::now()->startOfMonth()->toDateString(), BusinessDate::today()];
        $present = AttendanceRecord::query()->where('employee_id', $employee->id)->where('state', '!=', 'rejected')->whereNotNull('clock_in_at')
            ->whereDate('work_date', '>=', $start)->whereDate('work_date', '<=', $today)->get()->map(fn (AttendanceRecord $r) => $r->work_date->toDateString())->unique();
        $onLeave = $this->leave->approved([$employee->id], $start, $today)->pluck('date')->all();
        $entries = $this->shifts->between($employee->id, $start, $today);
        $scheduled = $entries->where('kind', 'shift')->filter(fn (ShiftEntry $s) => ! in_array($s->work_date->toDateString(), $onLeave, true)
            && ($s->work_date->toDateString() < $today || $present->contains($s->work_date->toDateString()) || $s->ends_at->lte(now())));
        $attended = $scheduled->filter(fn (ShiftEntry $s) => $present->contains($s->work_date->toDateString()))->count();

        return ['present' => $present->count(), 'scheduled' => $scheduled->count(), 'attended' => $attended,
            'rate' => $scheduled->isEmpty() ? null : (int) round($attended / $scheduled->count() * 100),
            'shift_today' => $entries->first(fn (ShiftEntry $s) => $s->work_date->toDateString() === $today)];
    }

    /** Shift terbit berikutnya yang belum selesai (shift malam kemarin yang masih berjalan ikut). */
    private function nextShift(Employee $employee): ?ShiftEntry
    {
        return $this->shifts->between($employee->id, BusinessDate::now()->subDay()->toDateString(), BusinessDate::now()->addDays(self::LOOK_AHEAD_DAYS)->toDateString())
            ->first(fn (ShiftEntry $s) => $s->kind === 'shift' && $s->ends_at->gt(now()))?->loadMissing('templateVersion.template', 'site');
    }
}
