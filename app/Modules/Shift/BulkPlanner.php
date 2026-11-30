<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Support\Concurrency\RecordVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SHF-003 + SHF-005: rencana jadwal untuk satu kelompok penempatan (site, proyek, jabatan, unit, atau orang tertentu), sekali jalan per orang
 * (keputusan pemilik proyek 2026-11-28). Tidak menulis apa pun. Peringkat sumber: individu/impor > massal > pola; yang lebih tinggi hanya
 * ditimpa bila diminta. Tanggal pengecualian menjadi libur untuk mode shift dan pola. TODO-DEC-02
 */
class BulkPlanner
{
    public const MODES = ['shift', 'off', 'none', 'pattern'];

    /** Batas teknis baris sekali jalan. */
    public const MAX_ROWS = 5000;

    public function __construct(
        private readonly ShiftScope $scope, private readonly ShiftAccess $access, private readonly ShiftRules $rules, private readonly PublishPlanner $ranges,
        private readonly EmployeeEmploymentReader $employments,
    ) {}

    public function authorize(User $actor): void
    {
        if (! collect(ShiftAccess::WRITE)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(ShiftAccess::WRITE[0]);
        }
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>, version: string, employees: list<int>}
     */
    public function plan(User $actor, array $spec): array
    {
        $this->authorize($actor);
        ['from' => $from, 'to' => $to] = $this->ranges->range($spec);
        $mode = (string) ($spec['mode'] ?? '');
        [$template, $days] = $this->source($mode, $spec);
        $placements = $this->placements($actor, $spec, $from, $to);
        $employees = $placements->pluck('employee_id')->unique()->sort()->values()->all();

        $existing = ShiftEntry::query()->whereIn('employee_id', $employees)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->whereIn('state', ['draft', 'in_review', 'published'])->orderBy('id')->get();
        $bySlot = $existing->groupBy(fn (ShiftEntry $e) => $e->employee_id.':'.$e->work_date->toDateString());
        $holidays = ($spec['holidays'] ?? true) && in_array($mode, ['shift', 'pattern'], true)
            ? ShiftCalendarException::query()->where('status', 'active')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get() : collect();

        $weekdays = array_map('intval', array_values(array_filter((array) ($spec['weekdays'] ?? [])))) ?: range(1, 7);
        $offset = max(0, (int) ($spec['offset'] ?? 0));
        $rows = $candidates = [];

        foreach ($placements as $placement) {
            $start = max($from, $placement->start_date->toDateString());
            $end = min($to, $placement->end_date->toDateString());

            for ($day = Carbon::parse($start); $day->toDateString() <= $end; $day->addDay()) {
                $date = $day->toDateString();
                $key = $placement->employee_id.':'.$date;

                if (! in_array($day->dayOfWeekIso, $weekdays, true)) {
                    continue;
                }

                if (isset($rows[$key])) { // dua penempatan pada tanggal yang sama: satu shift per tanggal
                    unset($candidates[$key]);
                    $rows[$key] = ['action' => 'blocked', 'reason' => null, 'errors' => [__('shf::shf.errors.choose_placement')]] + $rows[$key];

                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages(['to' => __('shf::shf.errors.too_many_rows', ['max' => self::MAX_ROWS])]);
                }

                $slot = $bySlot->get($key, collect());
                $open = $slot->first(fn (ShiftEntry $e) => in_array($e->state, ShiftEntry::OPEN, true));
                $live = $slot->firstWhere('state', 'published');
                $current = $open ?? $live;
                $row = ['employee_id' => $placement->employee_id, 'employee' => $placement->employee, 'date' => $date, 'current' => $current, 'candidate' => null, 'reason' => null, 'errors' => []];

                if ($open?->state === 'in_review') {
                    $rows[$key] = ['action' => 'blocked', 'errors' => [__('shf::shf.errors.in_review')]] + $row;

                    continue;
                }

                [$kind, $chosen, $note] = [$mode, $template, null];

                if ($mode === 'pattern') {
                    $chosen = $days[($offset + (int) Carbon::parse($from)->diffInDays($day)) % count($days)];
                    $kind = $chosen === null ? 'off' : 'shift';
                }

                $holiday = $holidays->first(fn (ShiftCalendarException $x) => $x->date->toDateString() === $date && ($x->site_id === null || $x->site_id === $placement->site_id));

                if ($holiday !== null) {
                    [$kind, $chosen, $note] = ['off', null, $holiday->name];
                }

                $source = $mode === 'pattern' ? 'pattern' : 'bulk';
                $protected = $current !== null && ShiftEntry::RANK[$current->source] > ShiftEntry::RANK[$source] && ! ($spec['overwrite'] ?? false);

                if ($protected) {
                    $rows[$key] = ['action' => 'skip', 'reason' => 'protected'] + $row;

                    continue;
                }

                if ($current !== null && ! $this->access->allowsAny($actor, ShiftAccess::WRITE, $current)) {
                    $rows[$key] = ['action' => 'blocked', 'errors' => [__('shf::shf.errors.outside_scope')]] + $row;

                    continue;
                }

                if ($kind === 'none') {
                    if ($live !== null && $live->kind !== 'none') {
                        $candidates[$key] = $this->rules->build($live->assignment, $date, 'none', null, 'bulk');
                        $rows[$key] = ['action' => 'replace', 'candidate' => $candidates[$key]] + $row;
                    } else {
                        $rows[$key] = ($open !== null ? ['action' => 'discard'] : ['action' => 'skip', 'reason' => 'nothing']) + $row;
                    }

                    continue;
                }

                try {
                    $candidate = $this->rules->build($placement, $date, $kind, $chosen, $source, $note);
                } catch (ValidationException $e) {
                    $rows[$key] = ['action' => 'blocked', 'errors' => collect($e->errors())->flatten()->all()] + $row;

                    continue;
                }

                if ($current !== null && $current->kind === $kind && $current->template_version_id === $candidate->template_version_id && $current->note === $candidate->note) {
                    $rows[$key] = ['action' => 'skip', 'reason' => 'same'] + $row;

                    continue;
                }

                $candidates[$key] = $candidate;
                $rows[$key] = ['action' => $current === null ? 'create' : 'replace', 'candidate' => $candidate] + $row;
            }
        }

        foreach ($this->rules->blocked($candidates) as $key => $errors) {
            $rows[$key] = ['action' => 'blocked', 'errors' => $errors, 'candidate' => null] + $rows[$key];
        }

        $rows = collect($rows)->sortBy([['employee_id', 'asc'], ['date', 'asc']])->values();
        $counts = array_merge(['create' => 0, 'replace' => 0, 'discard' => 0, 'skip' => 0, 'blocked' => 0], $rows->countBy('action')->all());

        return ['rows' => $rows->all(), 'counts' => $counts, 'version' => RecordVersion::of($existing), 'employees' => $employees];
    }

    /** @param array<string, mixed> $spec @return array{0: ?ShiftTemplate, 1: list<?ShiftTemplate>} */
    private function source(string $mode, array $spec): array
    {
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => __('shf::shf.errors.mode')]);
        }

        if ($mode === 'shift') {
            $template = ShiftTemplate::query()->where('status', 'active')->find((int) ($spec['template_id'] ?? 0));

            return [$template ?? throw ValidationException::withMessages(['template_id' => __('shf::shf.errors.template')]), []];
        }

        if ($mode === 'pattern') {
            $pattern = ShiftPattern::query()->where('status', 'active')->with('days.template')->find((int) ($spec['pattern_id'] ?? 0));

            if ($pattern === null || $pattern->days->isEmpty()) {
                throw ValidationException::withMessages(['pattern_id' => __('shf::shf.errors.pattern')]);
            }

            return [null, $pattern->days->map(fn ($day) => $day->template)->all()];
        }

        return [null, []];
    }

    /** @param array<string, mixed> $spec @return Collection<int, Assignment> */
    private function placements(User $actor, array $spec, string $from, string $to): Collection
    {
        [$site, $project, $position, $unit] = array_map(fn (string $key) => (int) ($spec[$key] ?? 0), ['site_id', 'project_id', 'position_id', 'unit_id']);
        $ids = array_values(array_filter(array_map('intval', (array) ($spec['employee_ids'] ?? []))));

        if ($site === 0 && $project === 0 && $ids === []) {
            throw ValidationException::withMessages(['site_id' => __('shf::shf.errors.group')]);
        }

        return $this->scope->placements($actor, ShiftAccess::WRITE)
            ->whereDate('assignments.start_date', '<=', $to)->whereDate('assignments.end_date', '>=', $from)
            ->when($site > 0, fn ($q) => $q->where('assignments.site_id', $site))
            ->when($project > 0, fn ($q) => $q->where('assignments.project_id', $project))
            ->when($position > 0, fn ($q) => $q->where('assignments.position_id', $position))
            ->when($unit > 0, fn ($q) => $q->whereIn('assignments.employee_id', $this->employments->employeeIdsWhere('unit_id', [$unit], BusinessDate::now())))
            ->when($ids !== [], fn ($q) => $q->whereIn('assignments.employee_id', $ids))
            ->whereIn('assignments.employee_id', Employee::query()->where('status', 'active')->select('id'))
            ->with(['employee', 'site'])->orderBy('assignments.employee_id')->orderBy('assignments.start_date')->get();
    }
}
