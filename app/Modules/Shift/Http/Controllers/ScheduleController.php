<?php

namespace App\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Shift\Actions\DiscardShiftDraft;
use App\Modules\Shift\Actions\PublishShifts;
use App\Modules\Shift\Actions\SaveShiftEntry;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\PublishPlanner;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftPublisher;
use App\Modules\Shift\ShiftRules;
use App\Modules\Shift\ShiftScope;
use App\Modules\Site\Models\Site;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-SHF-01 Management: grid, sel, publikasi, dan koreksi. Daftar dibatasi scope (ShiftScope); semua perubahan lewat Action. */
class ScheduleController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftAccess $access, private readonly ShiftRules $rules) {}

    public function index(Request $request, PositionNames $positions, OrgGraph $graph, EmployeeEmploymentReader $employments)
    {
        $user = $request->user();
        $from = $this->day($request->query('from')) ?? BusinessDate::now()->startOfWeek()->toDateString();
        $length = in_array((int) $request->query('days'), [7, 14], true) ? (int) $request->query('days') : 7;
        $dates = array_map(fn (int $i) => Carbon::parse($from)->addDays($i), range(0, $length - 1));
        $to = end($dates)->toDateString();
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        [$site, $project, $position, $unit] = array_map(fn ($key) => (int) $request->query($key, 0), ['site', 'project', 'position', 'unit']);

        $visible = fn () => $this->scope->placements($user, 'SHF.view')->whereDate('assignments.start_date', '<=', $to)->whereDate('assignments.end_date', '>=', $from);
        $matching = $visible()
            ->when($site > 0, fn ($q) => $q->where('assignments.site_id', $site))
            ->when($project > 0, fn ($q) => $q->where('assignments.project_id', $project))
            ->when($position > 0, fn ($q) => $q->where('assignments.position_id', $position))
            ->when($unit > 0, fn ($q) => $q->whereIn('assignments.employee_id', $employments->employeeIdsWhere('unit_id', [$unit], BusinessDate::now())));

        $employees = Employee::query()->whereIn('id', (clone $matching)->select('assignments.employee_id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)))
            ->orderBy('full_name')->orderBy('id')->paginate(20)->withPath($request->url())->appends($request->query());
        $ids = $employees->getCollection()->pluck('id')->all();

        $entries = $this->scope->apply(ShiftEntry::query(), $user, 'SHF.view')->whereIn('employee_id', $ids)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->whereIn('state', ['draft', 'in_review', 'published'])->orderBy('id')->get();

        return view('shf::index', [
            'dates' => $dates, 'from' => $from, 'length' => $length, 'search' => $search, 'site' => $site, 'project' => $project, 'position' => $position, 'unit' => $unit,
            'employees' => $employees,
            'placements' => (clone $matching)->whereIn('assignments.employee_id', $ids)->with('site')->get()->groupBy('employee_id'),
            'entries' => $entries->groupBy(fn (ShiftEntry $e) => $e->employee_id.':'.$e->work_date->toDateString()),
            'problems' => $entries->where('state', 'draft')->filter(fn (ShiftEntry $e) => $this->rules->errors($e) !== [])->pluck('id')->flip(),
            // Pilihan filter hanya dari penempatan yang boleh dilihat.
            'siteFilter' => Site::query()->whereIn('id', $visible()->select('assignments.site_id'))->orderBy('name')->pluck('name', 'id'),
            'projectFilter' => Project::query()->whereIn('id', $visible()->select('assignments.project_id'))->orderBy('name')->pluck('name', 'id'),
            'positionFilter' => $positions->for($visible()->distinct()->pluck('assignments.position_id')->all()),
            'unitFilter' => $graph->unitsOn(BusinessDate::now())->filter(fn ($v) => $v->is_active)->sortBy('name')->mapWithKeys(fn ($v, $id) => [$id => $v->name]),
            'canWrite' => $this->holdsAny(ShiftAccess::WRITE), 'canPublish' => Access::allows('SHF.publish'),
        ]);
    }

    public function entry(Request $request)
    {
        $user = $request->user();
        $date = $this->day($request->query('date')) ?? abort(404);
        $employeeId = (int) $request->query('employee');
        $placements = $this->scope->placements($user, 'SHF.view')->where('assignments.employee_id', $employeeId)->covering($date)->with(['site', 'project'])->get();
        $history = $this->scope->apply(ShiftEntry::query(), $user, 'SHF.view')->where('employee_id', $employeeId)->whereDate('work_date', $date)->with('site')->orderByDesc('revision')->get();

        abort_if($placements->isEmpty() && $history->isEmpty(), 404);

        $writable = $placements->filter(fn ($p) => $this->access->allowsAny($user, ShiftAccess::WRITE, $p))->values();
        $draft = $history->first(fn (ShiftEntry $e) => in_array($e->state, ShiftEntry::OPEN, true));

        return view('shf::entry', [
            'employee' => Employee::query()->findOrFail($employeeId), 'date' => $date, 'placements' => $placements, 'writable' => $writable, 'history' => $history,
            'draft' => $draft, 'live' => $history->firstWhere('state', 'published'),
            'problems' => $draft?->state === 'draft' ? array_values($this->rules->errors($draft)) : [],
            'templates' => ShiftTemplate::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('site_id')->orWhereIn('site_id', $writable->pluck('site_id')))->orderBy('code')->get()
                ->map(fn (ShiftTemplate $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'version' => $t->versionOn($date)])->filter(fn ($t) => $t['version'] !== null),
            // Sidik seluruh versi tanggal itu (UX-14); isinya tidak dapat dibaca dari nilai ini.
            'version' => RecordVersion::of(ShiftEntry::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->orderBy('revision')->get()),
            'past' => $placements->isNotEmpty() && $date < now($placements->first()->site->timezone)->toDateString(),
        ]);
    }

    public function save(Request $request, SaveShiftEntry $save): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'assignment_id' => ['nullable', 'integer'], 'work_date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', 'string', 'max:5'], 'template_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        if (! empty($data['assignment_id'])) {
            $this->access->authorizeAny($request->user(), ShiftAccess::WRITE, Assignment::query()->where('employee_id', $data['employee_id'])->findOrFail($data['assignment_id']));
        }

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key'], $version), 'shf::shf.ui.draft_saved', route('shf.entry', ['employee' => $data['employee_id'], 'date' => $data['work_date']]));
    }

    public function discard(Request $request, ShiftEntry $entry, DiscardShiftDraft $discard): RedirectResponse
    {
        $this->access->authorizeAny($request->user(), ShiftAccess::WRITE, $entry);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $discard->handle($request->user(), $entry, $data['key'], $version), 'shf::shf.ui.discarded_ok', route('shf.entry', ['employee' => $entry->employee_id, 'date' => $entry->work_date->toDateString()]));
    }

    public function publishForm(Request $request, PublishPlanner $planner, ShiftPublisher $publisher)
    {
        $user = $request->user();
        $filter = ['from' => (string) $request->query('from', BusinessDate::today()), 'to' => (string) $request->query('to', BusinessDate::now()->addDays(13)->toDateString()), 'site_id' => (int) $request->query('site_id', 0)];
        $canPublish = Access::allows('SHF.publish');
        $canSubmit = $this->holdsAny(ShiftAccess::WRITE);
        $preview = ['ready' => collect(), 'blocked' => [], 'version' => ''];
        $past = collect();
        $correctionVersion = '';
        $problem = null;

        try {
            if ($canSubmit) {
                $own = $planner->drafts($user, $filter, ShiftAccess::WRITE);
                [$past, $current] = $own->partition(fn (ShiftEntry $e) => $planner->isPast($e));
                $correctionVersion = RecordVersion::of($own);
            }

            if ($canPublish) {
                $preview = $planner->preview($user, $filter);
            } elseif ($canSubmit) {
                $preview = $publisher->split($current) + ['version' => ''];
            }
        } catch (ValidationException $e) {
            $problem = collect($e->errors())->flatten()->first();
        }

        $past = $past->values();
        $preview['ready']->each->loadMissing(['employee', 'site']);
        collect($preview['blocked'])->each(fn ($b) => $b['entry']->loadMissing(['employee', 'site']));
        $past->each->loadMissing(['employee', 'site']);

        return view('shf::publish', [
            'filter' => $filter, 'ready' => $preview['ready'], 'blocked' => $preview['blocked'], 'version' => $preview['version'], 'past' => $past, 'correctionVersion' => $correctionVersion,
            'problem' => $problem, 'canPublish' => $canPublish, 'canSubmit' => $canSubmit,
            'siteFilter' => Site::query()->whereIn('id', $this->scope->placements($user, ['SHF.publish', ...ShiftAccess::WRITE])->select('assignments.site_id'))->orderBy('name')->pluck('name', 'id'),
            'corrections' => $this->scope->apply(ShiftCorrection::query(), $user, 'SHF.view')->with(['site', 'project'])->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function publish(Request $request, PublishShifts $publish): RedirectResponse
    {
        $data = $this->range($request);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $publish->handle($request->user(), $data, $data['key'], $version), 'shf::shf.ui.published_ok', route('shf.publish', collect($data)->except('key')->filter()->all()));
    }

    public function submitCorrection(Request $request, SubmitShiftCorrection $submit): RedirectResponse
    {
        $data = $this->range($request) + $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['reason'], $data['key'], $version), 'shf::shf.ui.correction_ok',
            route('shf.publish', collect($data)->only(['from', 'to', 'site_id'])->filter()->all()));
    }

    public function correction(Request $request, ShiftCorrection $correction)
    {
        Gate::forUser($request->user())->authorize('SHF.view', $correction);
        $correction->load(['site', 'project']);
        $entries = $correction->entries()->with(['employee', 'templateVersion'])->get();
        // Versi terbit yang diubah: baris terbit atau digantikan pada tanggal yang sama dengan revisi sebelum baris koreksi.
        $before = $entries->mapWithKeys(fn (ShiftEntry $e) => [$e->id => ShiftEntry::query()->where('employee_id', $e->employee_id)->whereDate('work_date', $e->work_date)
            ->where('revision', '<', $e->revision)->whereIn('state', ['published', 'superseded'])->orderByDesc('revision')->first()]);

        return view('shf::correction', ['correction' => $correction, 'entries' => $entries, 'before' => $before]);
    }

    /** @return array{from: string, to: string, site_id: ?int, key: string} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'], 'site_id' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $data + ['site_id' => null];
    }

    /** @param list<string> $permissions */
    private function holdsAny(array $permissions): bool
    {
        return collect($permissions)->contains(fn (string $p) => Access::allows($p));
    }

    private function day(mixed $value): ?string
    {
        try {
            return $value ? ShiftRules::date($value, 'date') : null;
        } catch (ValidationException) {
            return null;
        }
    }
}
