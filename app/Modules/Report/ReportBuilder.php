<?php

namespace App\Modules\Report;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\RecapReader;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Manpower\FulfillmentReader;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopeRefs;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menyusun baris rincian; ringkasan SELALU dijumlahkan dari baris itu, sehingga angka ringkasan sama dengan rincian berfilter identik
 * (UAT-RPT). Pratinjau dan ekspor memakai penyusun yang sama.
 */
class ReportBuilder
{
    public const MAX_DAYS = 31;

    public function __construct(
        private readonly ScopeRefs $refs, private readonly ReportAccess $access, private readonly FulfillmentReader $fulfillment, private readonly PositionNames $positions,
        private readonly RecapReader $recap, private readonly EmployeeEmploymentReader $employments,
    ) {}

    /** @return array<string, mixed> filter yang sudah dibersihkan; disimpan bersama ekspor */
    public function filters(string $type, array $input): array
    {
        $date = fn (string $key, string $default) => is_string($input[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key]) && strtotime($input[$key]) !== false ? $input[$key] : $default;
        $id = fn (string $key) => is_numeric($input[$key] ?? null) && (int) $input[$key] > 0 ? (int) $input[$key] : null;

        if ($type === 'payroll') {
            return ['period' => $id('period')];
        }

        $common = ['project' => $id('project'), 'site' => $id('site'), 'group' => in_array($input['group'] ?? null, ServiceType::GROUPS, true) ? $input['group'] : ''];

        if ($type === 'workforce') {
            return ['date' => $date('date', BusinessDate::today())] + $common;
        }

        $to = min($date('to', BusinessDate::today()), BusinessDate::today());
        $from = $date('from', Carbon::parse($to)->startOfMonth()->toDateString());

        if ($from > $to || Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MAX_DAYS) {
            ReportAccess::fail('from', 'range', ['days' => self::MAX_DAYS]);
        }

        return ['from' => $from, 'to' => $to] + $common;
    }

    /** @param list<string> $permissions @return array{columns: list<string>, rows: Collection<int, array<string, mixed>>, summary: array<string, int|float|null>} */
    public function build(string $type, User $user, array $permissions, array $filters): array
    {
        return match ($type) {
            'workforce' => $this->workforce($user, $permissions, $filters),
            'attendance' => $this->attendance($user, $permissions, $filters),
            'payroll' => $this->payroll($user, $permissions, $filters),
        };
    }

    private function workforce(User $user, array $permissions, array $filters): array
    {
        $date = $filters['date'];
        $projects = Project::query()->whereIn('status', ['active', 'closing'])->whereDate('start_date', '<=', $date)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
            ->when($filters['project'], fn ($q, $id) => $q->whereKey($id))
            ->when($filters['group'] !== '', fn ($q) => $q->whereIn('service_type_id', ServiceType::query()->where('service_group', $filters['group'])->select('id')))
            ->orderBy('code')->get();
        $sites = Site::query()->pluck('name', 'id');
        $rows = collect();

        foreach ($projects as $project) {
            $lines = $this->fulfillment->lines($project, $date)->filter(fn (array $line) => ! $filters['site'] || $line['site_id'] === $filters['site']);

            // Laporan kuota hanya untuk scope proyek, site, atau wilayah; scope unit tidak membuka proyek (default deny).
            foreach ($permissions as $permission) {
                $refs = $this->refs->for($user, $permission);

                if ($refs !== null && ! in_array($project->id, $refs['project'], true)) {
                    $allowed = $this->siteIds($refs);
                    $lines = $lines->filter(fn (array $line) => $line['site_id'] !== null && in_array((int) $line['site_id'], $allowed, true));
                }
            }

            $names = $this->positions->for($lines->pluck('position_id')->unique()->all());

            foreach ($lines as $line) {
                $rows->push([
                    'project' => $project->code.' · '.$project->name, 'position' => $names->get($line['position_id']), 'site' => $line['site_id'] === null ? __('rpt::rpt.ui.all_sites') : $sites->get($line['site_id']),
                    'quota' => $line['quota'], 'filled' => $line['filled'], 'shortage' => $line['shortage'], 'fulfillment' => $line['fulfillment'], 'requested' => $line['requested'],
                ]);
            }
        }

        $counted = $rows->whereNotNull('quota')->whereNotNull('shortage');

        return ['columns' => ['project', 'position', 'site', 'quota', 'filled', 'shortage', 'fulfillment', 'requested'], 'rows' => $rows,
            'summary' => ['lines' => $rows->count(), 'filled' => (int) $rows->sum('filled'), 'quota' => $counted->isEmpty() ? null : (int) $counted->sum('quota'),
                'shortage' => $counted->isEmpty() ? null : (int) $counted->sum('shortage'), 'requested' => (int) $rows->sum('requested')]];
    }

    private function attendance(User $user, array $permissions, array $filters): array
    {
        [$from, $to] = [$filters['from'], $filters['to']];
        $projects = $filters['group'] !== '' ? Project::query()->whereIn('service_type_id', ServiceType::query()->where('service_group', $filters['group'])->select('id'))->pluck('id')->all() : null;
        $range = fn ($query) => $query->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when($filters['project'], fn ($q, $id) => $q->where('project_id', $id))->when($filters['site'], fn ($q, $id) => $q->where('site_id', $id))
            ->when($projects !== null, fn ($q) => $q->whereIn('project_id', $projects));
        $scopes = [];

        foreach ($permissions as $permission) {
            $refs = $this->refs->for($user, $permission);

            if ($refs !== null) {
                $scopes[] = ['project' => $refs['project'], 'site' => $this->siteIds($refs),
                    'employee' => $refs['unit'] === [] ? [] : $this->employments->employeeIdsWhere('unit_id', $refs['unit'], Carbon::parse($to))->pluck('employee_id')->all()];
            }
        }

        $ids = $range(ShiftEntry::query())->where('state', 'published')->pluck('employee_id')->merge($range(AttendanceRecord::query())->pluck('employee_id'))->unique()->values();
        $rows = collect();

        foreach ($ids as $id) {
            $days = collect($this->recap->own((int) $id, $from, $to)['days'])->filter(function (array $day) use ($filters, $projects, $scopes) {
                $source = $day['record'] ?? $day['shift'];
                [$project, $site, $employee] = [(int) $source->project_id, (int) $source->site_id, (int) $day['employee_id']];

                if ($day['status'] === 'off' || ($filters['project'] && $project !== $filters['project']) || ($filters['site'] && $site !== $filters['site']) || ($projects !== null && ! in_array($project, $projects, true))) {
                    return false;
                }

                // Harus lolos scope setiap izin.
                return collect($scopes)->every(fn (array $s) => in_array($project, $s['project'], true) || in_array($site, $s['site'], true) || in_array($employee, $s['employee'], true));
            });

            foreach ($days->groupBy(fn (array $day) => $day['site']?->id ?? 0) as $own) {
                $count = fn (string ...$statuses) => $own->whereIn('status', $statuses)->count();
                $rows->push([
                    'number' => $own->first()['employee']->employee_number, 'name' => $own->first()['employee']->full_name, 'site' => $own->first()['site']?->name,
                    'scheduled' => $own->count(), 'present' => $count('present'), 'late' => $count('late'), 'incomplete' => $count('incomplete'),
                    'absent' => $count('no_record', 'rejected'), 'leave' => $count('leave'), 'pending' => $count('in_progress', 'scheduled', 'not_yet'),
                ]);
            }
        }

        $rows = $rows->sortBy([['site', 'asc'], ['name', 'asc'], ['number', 'asc']])->values();
        $summary = ['employees' => $rows->pluck('number')->unique()->count()];

        foreach (['scheduled', 'present', 'late', 'incomplete', 'absent', 'leave', 'pending'] as $column) {
            $summary[$column] = (int) $rows->sum($column);
        }

        return ['columns' => ['number', 'name', 'site', 'scheduled', 'present', 'late', 'incomplete', 'absent', 'leave', 'pending'], 'rows' => $rows, 'summary' => $summary];
    }

    private function payroll(User $user, array $permissions, array $filters): array
    {
        $period = PayrollPeriod::query()->find($filters['period']) ?? ReportAccess::fail('period', 'period');
        abort_unless($this->access->payroll($user, $permissions, $period), 404);
        $results = PayResult::query()->where('period_id', $period->id)->with('employee')->get()->sortBy(fn (PayResult $r) => $r->employee->full_name)->values();
        $ok = fn (PayResult $r) => $r->getAttribute('status') === 'ok';
        // Baris yang gagal dihitung ditandai belum tersedia, bukan nol.
        $rows = $results->map(fn (PayResult $r) => [
            'number' => $r->employee->employee_number, 'name' => $r->employee->full_name, 'state' => __('rpt::rpt.state.'.($ok($r) ? 'ok' : 'blocked')),
            'gross' => $ok($r) ? (float) $r->gross : null, 'deductions' => $ok($r) ? (float) $r->deductions : null, 'net' => $ok($r) ? (float) $r->net : null,
        ]);
        $calculated = $rows->whereNotNull('net');
        $total = fn (string $column) => $calculated->isEmpty() ? null : round((float) $calculated->sum($column), 2);

        return ['columns' => ['number', 'name', 'state', 'gross', 'deductions', 'net'], 'rows' => $rows,
            'summary' => ['employees' => $rows->count(), 'blocked' => $rows->count() - $calculated->count(), 'gross' => $total('gross'), 'deductions' => $total('deductions'), 'net' => $total('net')]];
    }

    /** @param array{project: list<int>, site: list<int>, region: list<int>, unit: list<int>} $refs @return list<int> */
    private function siteIds(array $refs): array
    {
        return array_values(array_unique(array_map('intval', [...$refs['site'], ...Site::query()->whereIn('region_id', $refs['region'])->pluck('id')->all()])));
    }

    /** Daftar pilihan filter sesuai scope. @return array{project: array<int, string>, site: array<int, string>} */
    public function options(User $user): array
    {
        $refs = $this->refs->for($user, 'RPT.view');

        if ($refs === null) {
            return ['project' => Project::query()->orderBy('name')->pluck('name', 'id')->all(), 'site' => Site::query()->orderBy('name')->pluck('name', 'id')->all()];
        }

        $sites = $this->siteIds($refs);
        $placed = Assignment::query()->whereNull('cancelled_at')->where(fn ($q) => $q->whereIn('project_id', $refs['project'])->orWhereIn('site_id', $sites))->get(['project_id', 'site_id']);

        return ['project' => Project::query()->whereIn('id', [...$refs['project'], ...$placed->pluck('project_id')->all()])->orderBy('name')->pluck('name', 'id')->all(),
            'site' => Site::query()->whereIn('id', [...$sites, ...$placed->pluck('site_id')->filter()->all()])->orderBy('name')->pluck('name', 'id')->all()];
    }
}
