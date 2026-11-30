<?php

namespace App\Modules\ClientPortal;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Parameters;
use App\Modules\Manpower\FulfillmentReader;
use App\Modules\Project\Models\Project;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\Site;
use App\Modules\Work\Models\WorkReport;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * CPT-002/003: penempatan, pemenuhan, ringkasan kehadiran, dan laporan kerja yang disetujui. Tanpa NIK, gaji, rekening, dokumen, atau isi
 * laporan. Nama karyawan hanya bila `cpt.show_employee_names` diaktifkan (field yang disepakati belum diputuskan, TODO-DEC-09).
 */
class ClientReport
{
    public function __construct(private readonly ClientScope $scope, private readonly FulfillmentReader $fulfillment, private readonly PositionNames $positions, private readonly Parameters $parameters) {}

    /** @return array{from: string, to: string, site: ?int} */
    public function filters(array $input): array
    {
        $date = fn (string $key, string $default) => is_string($input[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key]) && strtotime($input[$key]) !== false ? $input[$key] : $default;
        $to = min($date('to', BusinessDate::today()), BusinessDate::today());
        $from = min($date('from', Carbon::parse($to)->startOfMonth()->toDateString()), $to);

        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 62) {
            $from = Carbon::parse($to)->subDays(62)->toDateString();
        }

        return ['from' => $from, 'to' => $to, 'site' => is_numeric($input['site'] ?? null) && (int) $input['site'] > 0 ? (int) $input['site'] : null];
    }

    public function showsNames(): bool
    {
        return (bool) $this->parameters->get('cpt.show_employee_names'); // TODO-DEC-09
    }

    /** Penempatan pada tanggal akhir filter. @return Collection<int, array{employee: string, position: ?string, site: ?string, since: string}> */
    public function placements(User $user, Project $project, array $filters): Collection
    {
        $rows = $this->scope->limit(Assignment::query()->covering($filters['to']), $user, $project->id, $filters['site'])->with(['employee', 'site'])->orderBy('site_id')->orderBy('position_id')->get();
        $names = $this->positions->for($rows->pluck('position_id')->unique()->all());
        $show = $this->showsNames();

        return $rows->map(fn (Assignment $a) => ['employee' => $show ? $a->employee->full_name : $a->employee->employee_number, 'position' => $names->get($a->position_id), 'site' => $a->site?->name, 'since' => $a->start_date->toDateString()])->values();
    }

    /** @return Collection<int, array{position: ?string, site: ?string, quota: ?int, filled: int}> */
    public function fulfillment(User $user, Project $project, array $filters): Collection
    {
        $allowed = $this->scope->sites($user, $project->id);
        $lines = $this->fulfillment->lines($project, $filters['to'])
            ->filter(fn (array $l) => ($allowed === null || ($l['site_id'] !== null && in_array((int) $l['site_id'], $allowed, true))) && (! $filters['site'] || $l['site_id'] === $filters['site']));
        $names = $this->positions->for($lines->pluck('position_id')->unique()->all());
        $sites = Site::query()->whereIn('id', $lines->pluck('site_id')->filter())->pluck('name', 'id');

        return $lines->map(fn (array $l) => ['position' => $names->get($l['position_id']), 'site' => $l['site_id'] ? $sites->get($l['site_id']) : null, 'quota' => $l['quota'], 'filled' => $l['filled']])->values();
    }

    /** Ringkasan per site tanpa rincian per orang; tanpa jadwal = belum tersedia. @return Collection<int, array{site: ?string, scheduled: int, present: int}> */
    public function attendance(User $user, Project $project, array $filters): Collection
    {
        $range = fn ($query) => $this->scope->limit($query, $user, $project->id, $filters['site'])->whereDate('work_date', '>=', $filters['from'])->whereDate('work_date', '<=', $filters['to']);
        $scheduled = $range(ShiftEntry::query())->where('state', 'published')->where('kind', 'shift')->get(['site_id', 'employee_id', 'work_date']);
        $present = $range(AttendanceRecord::query())->where('state', '!=', 'rejected')->whereNotNull('clock_in_at')->get(['site_id', 'employee_id', 'work_date'])
            ->mapWithKeys(fn ($r) => [$r->employee_id.':'.$r->work_date->toDateString() => true]);
        $sites = Site::query()->whereIn('id', $scheduled->pluck('site_id'))->pluck('name', 'id');

        return $scheduled->groupBy('site_id')->map(fn (Collection $rows, $site) => ['site' => $sites->get($site), 'scheduled' => $rows->count(),
            'present' => $rows->filter(fn ($r) => $present->has($r->employee_id.':'.$r->work_date->toDateString()))->count()])->values();
    }

    /** Laporan kerja berstatus disetujui saja; tanpa isi jawaban dan foto. @return Collection<int, array{date: string, site: ?string, title: ?string, employee: ?string}> */
    public function reports(User $user, Project $project, array $filters): Collection
    {
        $show = $this->showsNames();

        return $this->scope->limit(WorkReport::query(), $user, $project->id, $filters['site'])->where('status', 'approved')->whereDate('work_date', '>=', $filters['from'])->whereDate('work_date', '<=', $filters['to'])
            ->with(['templateVersion.template', 'employee'])->orderByDesc('work_date')->orderByDesc('id')->limit(100)->get()
            ->map(fn (WorkReport $r) => ['date' => $r->work_date->toDateString(), 'site' => Site::query()->find($r->site_id)?->name, 'title' => $r->templateVersion?->template?->name,
                'employee' => $show ? $r->employee->full_name : $r->employee->employee_number]);
    }
}
