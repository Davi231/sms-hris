<?php

namespace App\Modules\Dashboard;

use App\Models\User;
use App\Modules\Approval\TaskInbox;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveReader;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopeRefs;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Angka dasbor dan daftar drill-down memakai kueri yang SAMA, sehingga jumlah kartu selalu sama dengan daftarnya. Setiap izin dalam
 * `$permissions` membatasi sendiri-sendiri (irisan): scope tidak digabung antar-aksi. Karyawan aktif ditentukan menurut tanggal efektif.
 * Definisi kehadiran mengikuti beranda karyawan: berjadwal (shift terbit, tanpa cuti disetujui) dan hadir (clock in tidak ditolak). TODO-DEC-02
 */
class DashboardMetrics
{
    public const METRICS = ['employees', 'sites', 'projects', 'scheduled', 'present', 'absent'];

    public function __construct(private readonly ScopeRefs $refs, private readonly EmployeeEmploymentReader $employments, private readonly LeaveReader $leave, private readonly TaskInbox $tasks) {}

    /** @return array{date: string, group: string, region: ?int, project: ?int, site: ?int} */
    public function filters(array $input): array
    {
        $date = is_string($input['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input['date']) && strtotime($input['date']) !== false ? $input['date'] : BusinessDate::today();
        $id = fn (string $key) => is_numeric($input[$key] ?? null) && (int) $input[$key] > 0 ? (int) $input[$key] : null;

        return ['date' => min($date, BusinessDate::today()), 'group' => in_array($input['group'] ?? null, ServiceType::GROUPS, true) ? $input['group'] : '',
            'region' => $id('region'), 'project' => $id('project'), 'site' => $id('site')];
    }

    /** @param list<string> $permissions @param array<string, mixed> $filters */
    public function query(string $metric, User $user, array $permissions, array $filters): Builder
    {
        return match ($metric) {
            'employees' => $this->employees($user, $permissions, $filters),
            'sites' => $this->sites($user, $permissions, $filters),
            'projects' => $this->projects($user, $permissions, $filters),
            'scheduled' => $this->scheduled($user, $permissions, $filters),
            'present' => $this->scheduled($user, $permissions, $filters)->whereIn('employee_id', $this->attended($filters['date'])),
            'absent' => $this->scheduled($user, $permissions, $filters)->whereNotIn('employee_id', $this->attended($filters['date'])),
        };
    }

    /** @param list<string> $permissions */
    public function employees(User $user, array $permissions, array $filters): Builder
    {
        $day = $filters['date'];
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $day.' 00:00:00', BusinessDate::zone())->addDay()->utc(); // awal hari berikutnya
        $query = Employee::query()->whereIn('employees.status', ['active', 'inactive'])
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('employees.status', 'active')->where(fn ($w) => $w->whereNull('activated_at')->orWhere('activated_at', '<', $start)))
                ->orWhere(fn ($i) => $i->where('employees.status', 'inactive')->where('activated_at', '<', $start)->where('deactivated_at', '>=', $start)));

        foreach ($permissions as $permission) {
            $refs = $this->refs->for($user, $permission);

            if ($refs !== null) {
                $query->where(function (Builder $q) use ($refs, $day) {
                    $q->whereIn('employees.id', $this->placements($day, $refs)->select('assignments.employee_id'));

                    if ($refs['unit'] !== []) {
                        $q->orWhereIn('employees.id', $this->employments->employeeIdsWhere('unit_id', $refs['unit'], Carbon::parse($day)));
                    }
                });
            }
        }

        if ($this->narrowed($filters)) {
            $query->whereIn('employees.id', $this->filtered(Assignment::query()->covering($day), $filters)->select('assignments.employee_id'));
        }

        return $query;
    }

    /** @param list<string> $permissions */
    public function sites(User $user, array $permissions, array $filters): Builder
    {
        $day = $filters['date'];
        $query = Site::query()->where('sites.status', 'active');

        foreach ($permissions as $permission) {
            $refs = $this->refs->for($user, $permission);

            if ($refs !== null) {
                $query->where(fn (Builder $q) => $q->whereIn('sites.id', $refs['site'])->orWhereIn('sites.region_id', $refs['region'])
                    ->orWhereIn('sites.id', $this->placements($day, $refs)->whereNotNull('assignments.site_id')->select('assignments.site_id')));
            }
        }

        $query->when($filters['site'], fn ($q, $id) => $q->where('sites.id', $id))->when($filters['region'], fn ($q, $id) => $q->where('sites.region_id', $id));

        if ($filters['project'] || $filters['group'] !== '') {
            $query->whereIn('sites.id', $this->filtered(Assignment::query()->covering($day), $filters)->whereNotNull('assignments.site_id')->select('assignments.site_id'));
        }

        return $query;
    }

    /** @param list<string> $permissions */
    public function projects(User $user, array $permissions, array $filters): Builder
    {
        $day = $filters['date'];
        $query = Project::query()->where('projects.status', 'active')->whereDate('start_date', '<=', $day)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $day));

        foreach ($permissions as $permission) {
            $refs = $this->refs->for($user, $permission);

            if ($refs !== null) {
                $query->where(fn (Builder $q) => $q->whereIn('projects.id', $refs['project'])->orWhereIn('projects.id', $this->placements($day, $refs)->select('assignments.project_id')));
            }
        }

        $query->when($filters['project'], fn ($q, $id) => $q->where('projects.id', $id))
            ->when($filters['group'] !== '', fn ($q) => $q->whereIn('projects.service_type_id', ServiceType::query()->where('service_group', $filters['group'])->select('id')));

        if ($filters['site'] || $filters['region']) {
            $query->whereIn('projects.id', $this->filtered(Assignment::query()->covering($day), $filters)->select('assignments.project_id'));
        }

        return $query;
    }

    /** Shift terbit pada tanggal itu, tanpa karyawan yang cuti disetujui. @param list<string> $permissions */
    public function scheduled(User $user, array $permissions, array $filters): Builder
    {
        $day = $filters['date'];
        $query = ShiftEntry::query()->where('shift_entries.state', 'published')->where('kind', 'shift')->whereDate('work_date', $day);

        foreach ($permissions as $permission) {
            $refs = $this->refs->for($user, $permission);

            if ($refs !== null) {
                $query->where(function (Builder $q) use ($refs, $day) {
                    $q->whereIn('shift_entries.project_id', $refs['project'])->orWhereIn('shift_entries.site_id', $refs['site'])
                        ->orWhereIn('shift_entries.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id'));

                    if ($refs['unit'] !== []) {
                        $q->orWhereIn('shift_entries.employee_id', $this->employments->employeeIdsWhere('unit_id', $refs['unit'], Carbon::parse($day)));
                    }
                });
            }
        }

        $query = $this->filtered($query, $filters, 'shift_entries');
        $onLeave = $this->leave->approved((clone $query)->pluck('employee_id')->unique()->all(), $day, $day)->pluck('employee_id')->unique()->all();

        return $query->whereNotIn('shift_entries.employee_id', $onLeave);
    }

    /** @return list<array{label: string, value: int}> satu karyawan dihitung sekali (penempatan pertama); tanpa penempatan = Internal */
    public function distribution(User $user, array $permissions, array $filters): array
    {
        $ids = $this->employees($user, $permissions, $filters)->pluck('employees.id');

        if ($ids->isEmpty()) {
            return [];
        }

        $groups = $this->filtered(Assignment::query()->covering($filters['date'])->whereIn('assignments.employee_id', $ids), $filters)->orderBy('assignments.id')
            ->with('project.serviceType')->get()->unique('employee_id')->countBy(fn (Assignment $a) => $a->project->serviceType->service_group);
        $segments = collect(ServiceType::GROUPS)->map(fn (string $g) => ['label' => __('pro::pro.groups.'.$g), 'value' => (int) $groups->get($g, 0)]);
        $segments->push(['label' => __('dash::dash.ui.internal'), 'value' => $ids->count() - (int) $groups->sum()]);

        return $segments->filter(fn (array $s) => $s['value'] > 0)->values()->all();
    }

    /** Persentase hadir per hari, 7 hari sampai tanggal filter; hari tanpa jadwal = null (belum tersedia, bukan nol). @return array{labels: list<string>, values: list<?float>} */
    public function trend(User $user, array $permissions, array $filters): array
    {
        $labels = [];
        $values = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::parse($filters['date'])->subDays($i);
            $at = ['date' => $day->toDateString()] + $filters;
            $scheduled = $this->scheduled($user, $permissions, $at)->count();
            $labels[] = $day->translatedFormat('d M');
            $values[] = $scheduled === 0 ? null : round($this->query('present', $user, $permissions, $at)->count() / $scheduled * 100, 1);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /** Pengajuan yang menunggu keputusan pengguna ini (mengikuti kewenangan di modul persetujuan). */
    public function pending(User $user): int
    {
        return $this->tasks->tasksFor($user)->count();
    }

    private function attended(string $date): Builder
    {
        return AttendanceRecord::query()->where('state', '!=', 'rejected')->whereNotNull('clock_in_at')->whereDate('work_date', $date)->select('employee_id');
    }

    private function narrowed(array $filters): bool
    {
        return $filters['group'] !== '' || $filters['region'] || $filters['project'] || $filters['site'];
    }

    private function filtered(Builder $query, array $filters, string $table = 'assignments'): Builder
    {
        return $query->when($filters['project'], fn ($q, $id) => $q->where("{$table}.project_id", $id))
            ->when($filters['site'], fn ($q, $id) => $q->where("{$table}.site_id", $id))
            ->when($filters['region'], fn ($q, $id) => $q->whereIn("{$table}.site_id", Site::query()->where('region_id', $id)->select('id')))
            ->when($filters['group'] !== '', fn ($q) => $q->whereIn("{$table}.project_id", Project::query()->whereIn('service_type_id', ServiceType::query()->where('service_group', $filters['group'])->select('id'))->select('id')));
    }

    /** @param array{project: list<int>, site: list<int>, region: list<int>, unit: list<int>} $refs */
    private function placements(string $date, array $refs): Builder
    {
        return Assignment::query()->covering($date)->where(fn ($w) => $w->whereIn('assignments.project_id', $refs['project'])->orWhereIn('assignments.site_id', $refs['site'])
            ->orWhereIn('assignments.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id')));
    }
}
