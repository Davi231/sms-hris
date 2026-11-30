<?php

namespace App\Modules\Assignment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Assignment\AssignmentAccess;
use App\Modules\Assignment\AssignmentRules;
use App\Modules\Assignment\AssignmentScope;
use App\Modules\Assignment\EmployeeLookup;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PlacementCheck;
use App\Modules\Assignment\PositionNames;
use App\Modules\Client\Models\Client;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-ASN-01 (`/placements`). Daftar dibatasi scope (AssignmentScope); objek atau tujuan di luar scope = 404, tanpa izin = 403. Semua perubahan lewat Action. */
class AssignmentController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly AssignmentAccess $access, private readonly PositionNames $positions) {}

    public function index(Request $request, AssignmentScope $scope)
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), Assignment::STATUSES, true) ? $request->query('status') : '';
        [$client, $project, $site, $position] = array_map(fn ($key) => (int) $request->query($key, 0), ['client', 'project', 'site', 'position']);
        [$on, $startFrom, $endTo] = array_map(fn ($key) => $this->day($request->query($key)), ['on', 'start_from', 'end_to']);
        $like = '%'.addcslashes($search, '%_\\').'%';
        $visible = fn () => $scope->apply(Assignment::query(), $request->user(), 'ASN.view');

        $rows = $visible()->with(['employee', 'project.client', 'site'])
            ->when($status !== '', fn ($q) => $q->withStatus($status))
            ->when($client > 0, fn ($q) => $q->whereIn('project_id', Project::query()->where('client_id', $client)->select('id')))
            ->when($project > 0, fn ($q) => $q->where('project_id', $project))
            ->when($site > 0, fn ($q) => $q->where('site_id', $site))
            ->when($position > 0, fn ($q) => $q->where('position_id', $position))
            ->when($on !== null, fn ($q) => $q->covering($on))
            ->when($startFrom !== null, fn ($q) => $q->whereDate('assignments.start_date', '>=', $startFrom))
            ->when($endTo !== null, fn ($q) => $q->whereDate('assignments.end_date', '<=', $endTo))
            ->when($search !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')))
            ->orderByDesc('start_date')->orderByDesc('id')->paginate(15)->withPath($request->url())->appends($request->query());

        // Pilihan filter hanya dari penempatan yang boleh dilihat.
        $projects = Project::query()->whereIn('id', $visible()->select('project_id'))->orderBy('name')->get(['id', 'name', 'client_id']);

        return view('asn::index', [
            'rows' => $rows, 'search' => $search, 'status' => $status, 'client' => $client, 'project' => $project, 'site' => $site, 'position' => $position, 'on' => $on ?? '', 'startFrom' => $startFrom ?? '', 'endTo' => $endTo ?? '',
            'clientFilter' => Client::query()->whereIn('id', $projects->pluck('client_id'))->orderBy('name')->pluck('name', 'id'),
            'projectFilter' => $projects->pluck('name', 'id'),
            'siteFilter' => Site::query()->whereIn('id', $visible()->select('site_id'))->orderBy('name')->pluck('name', 'id'),
            'positionFilter' => $this->positions->for($visible()->distinct()->pluck('position_id')->all()),
            'positionNames' => $this->positions->for($rows->getCollection()->pluck('position_id')->all()),
            'canCreate' => Access::allows('ASN.manage'),
        ]);
    }

    public function show(Request $request, Assignment $assignment, AccessEvaluator $evaluator, AssignmentRules $rules)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ASN.view', $this->access->subject($assignment, 'ASN.view'));
        $assignment->load(['employee', 'project.client', 'site', 'supervisor', 'changes', 'previous', 'successors']);
        $linked = collect([$assignment->previous])->filter()->merge($assignment->successors);
        $visible = $linked->filter(fn (Assignment $other) => $evaluator->simulate($user, 'ASN.view', $this->access->subject($other, 'ASN.view'))->allowed)->each->loadMissing(['project', 'site']);
        $editable = $assignment->cancelled_at === null && $assignment->end_date->toDateString() >= $assignment->site->today();

        return view('asn::show', [
            'earliestEnd' => max($assignment->start_date->toDateString(), $rules->earliestEnd($assignment->site)),
            'assignment' => $assignment, 'status' => $assignment->statusOn(), 'editable' => $editable, 'canManage' => Access::allows('ASN.manage', $assignment), 'canOverfill' => Access::allows('MAN.review'),
            'position' => $this->positions->for([$assignment->position_id])->get($assignment->position_id),
            'linked' => $visible, 'linkedHidden' => $linked->count() - $visible->count(),
            'actors' => User::query()->whereIn('id', $assignment->changes->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request, EmployeeLookup $lookup)
    {
        $number = trim((string) $request->query('number', ''));
        $employee = null;
        $lookupError = null;

        if ($number !== '') {
            try {
                $employee = $lookup->find($request->user(), $number);
            } catch (ValidationException $e) {
                $lookupError = $e->errors()['employee_number'][0];
            }
        }

        return $this->form($request->user(), $employee, null, ['employee_number' => $number], null, $lookupError);
    }

    public function check(Request $request, EmployeeLookup $lookup, PlacementCheck $check)
    {
        $this->authorizeDestination($request);

        return $this->returningTo($this->createUrl($request), function () use ($request, $lookup, $check) {
            [$data, $employee] = $this->placement($request, $lookup);

            return $this->form($request->user(), $employee, null, $request->all(), $check->conflicts($request->user(), $data));
        });
    }

    public function store(Request $request, EmployeeLookup $lookup, PlaceEmployee $place): RedirectResponse
    {
        $this->authorizeDestination($request);

        return $this->returningTo($this->createUrl($request), function () use ($request, $lookup, $place) {
            [$data] = $this->placement($request, $lookup);

            return $this->saved(fn () => $place->handle($request->user(), $data, $data['key']), 'asn::asn.ui.placed_ok');
        });
    }

    public function mutateForm(Request $request, Assignment $assignment)
    {
        $this->manageable($request, $assignment);

        return $this->form($request->user(), $assignment->employee, $assignment, [
            'slot' => $assignment->project_id.':'.$assignment->site_id, 'position_id' => $assignment->position_id, 'supervisor_email' => $assignment->supervisor?->email,
            'location_mode' => $assignment->location_mode, 'start_date' => max($assignment->site->today(), $assignment->start_date->copy()->addDay()->toDateString()),
            'end_date' => $assignment->end_date->toDateString(),
        ]);
    }

    public function mutateCheck(Request $request, Assignment $assignment, PlacementCheck $check)
    {
        $this->manageable($request, $assignment);
        $this->authorizeDestination($request);

        return $this->returningTo(route('asn.mutate.form', $assignment), function () use ($request, $assignment, $check) {
            $data = $this->payload($request);

            return $this->form($request->user(), $assignment->employee, $assignment, $request->all(), $check->conflicts($request->user(), $data, $assignment));
        });
    }

    public function mutate(Request $request, Assignment $assignment, MutateAssignment $mutate): RedirectResponse
    {
        $this->manageable($request, $assignment);
        $this->authorizeDestination($request);

        return $this->returningTo(route('asn.mutate.form', $assignment), function () use ($request, $assignment, $mutate) {
            $data = $this->payload($request);
            $version = $this->expectedVersion($request);

            return $this->saved(fn () => $mutate->handle($request->user(), $assignment, $data, $data['key'], $version), 'asn::asn.ui.mutated_ok');
        });
    }

    public function end(Request $request, Assignment $assignment, ChangeAssignmentEnd $change): RedirectResponse
    {
        $this->manageable($request, $assignment);
        $data = $request->validate(['end_date' => ['required', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500'], 'overfill_reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $change->handle($request->user(), $assignment, $data['end_date'], $data['reason'] ?? null, $data['key'], $data['overfill_reason'] ?? null, $version), 'asn::asn.ui.end_ok', route('asn.show', $assignment));
    }

    public function cancel(Request $request, Assignment $assignment, CancelAssignment $cancel): RedirectResponse
    {
        $this->manageable($request, $assignment);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $outcome = null;

        $response = $this->act(function () use ($request, $assignment, $cancel, $data, &$outcome) {
            $result = $cancel->handle($request->user(), $assignment, $data['reason'] ?? null, $data['key']);
            $outcome = $result?->restore_outcome;

            return $result;
        }, 'asn::asn.ui.cancelled_ok', route('asn.show', $assignment));

        // Pembatalan mutasi: katakan apakah penempatan asal ikut dipulihkan.
        return $outcome === null ? $response : $response->with('feedback', ['type' => $outcome === 'restored' ? 'success' : 'info',
            'message' => __('asn::asn.ui.cancelled_'.$outcome.'_ok'), 'id' => 'TRX-'.$assignment->id]);
    }

    /** @param array<string, mixed> $values @param array<string, mixed>|null $conflicts null = belum diperiksa */
    private function form(User $user, ?Employee $employee, ?Assignment $current, array $values, ?array $conflicts = null, ?string $lookupError = null)
    {
        $rules = app(AssignmentRules::class);

        return view('asn::form', [
            'employee' => $employee, 'current' => $current, 'values' => $values, 'conflicts' => $conflicts, 'lookupError' => $lookupError,
            'destinations' => $employee === null ? collect() : $this->destinations($user),
            'positions' => $employee === null ? collect() : app(OrgGraph::class)->positionsOn(BusinessDate::now())->filter(fn ($p) => $p->is_active)->sortBy('name'),
            'editable' => $current === null || ($current->cancelled_at === null && $current->end_date->toDateString() >= $current->site->today()),
            'earliest' => $current === null ? null : $rules->earliestStart($current->site),
            'canOverfill' => Access::allows('MAN.review'),
        ]);
    }

    /** Pasangan proyek Aktif + site Aktif tertaut yang berada dalam scope kelola pengguna. @return Collection<string, string> "proyek:site" => label */
    private function destinations(User $user): Collection
    {
        $links = ProjectSite::query()->where('is_active', true)->whereIn('project_id', Project::query()->where('status', 'active')->select('id'))
            ->whereIn('site_id', Site::query()->where('status', 'active')->select('id'))->with('project')->get();
        $sites = Site::query()->whereIn('id', $links->pluck('site_id'))->get()->keyBy('id');

        return $links->filter(fn (ProjectSite $link) => Access::allows('ASN.manage', (new Assignment(['project_id' => $link->project_id, 'site_id' => $link->site_id]))->setRelation('site', $sites[$link->site_id])))
            ->mapWithKeys(fn (ProjectSite $link) => [$link->project_id.':'.$link->site_id => $link->project->name.' — '.$sites[$link->site_id]->name])->sort();
    }

    /** @return array{project_id: int, site_id: int} */
    private function destination(Request $request): array
    {
        preg_match('/^(\d{1,18}):(\d{1,18})$/', (string) $request->input('slot'), $m);

        return ['project_id' => (int) ($m[1] ?? 0), 'site_id' => (int) ($m[2] ?? 0)];
    }

    /** Tujuan di luar scope kelola = 404 (sebelum validasi isian dan pencarian karyawan). */
    private function authorizeDestination(Request $request): void
    {
        Gate::forUser($request->user())->authorize('ASN.manage', new Assignment($this->destination($request)));
    }

    private function manageable(Request $request, Assignment $assignment): void
    {
        Gate::forUser($request->user())->authorize('ASN.manage', $assignment);
    }

    /** Isian formulir penempatan atau mutasi menjadi data Action. @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $data = $request->validate(['slot' => ['required', 'regex:/^\d{1,18}:\d{1,18}$/'], 'position_id' => ['required', 'integer'], 'supervisor_email' => ['nullable', 'email', 'max:190'],
            'location_mode' => ['required', 'string', 'max:8'], 'start_date' => ['required', 'string', 'max:10'], 'end_date' => ['required', 'string', 'max:10'],
            'reason' => ['nullable', 'string', 'max:500'], 'overfill_reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $email = $data['supervisor_email'] ?? null;
        $data['supervisor_user_id'] = $email === null ? null
            : (User::query()->where('email', $email)->first()?->id ?? throw ValidationException::withMessages(['supervisor_email' => __('asn::asn.errors.supervisor')]));

        return $data + $this->destination($request);
    }

    /** @return array{0: array<string, mixed>, 1: Employee} */
    private function placement(Request $request, EmployeeLookup $lookup): array
    {
        $number = (string) $request->validate(['employee_number' => ['required', 'string', 'max:30']])['employee_number'];
        $data = $this->payload($request);
        $employee = $lookup->find($request->user(), $number);

        return [['employee_id' => $employee->id] + $data, $employee];
    }

    /** Sukses diarahkan ke detail penempatan yang baru. @param Closure(): ?Assignment $save */
    private function saved(Closure $save, string $message): RedirectResponse
    {
        $created = null;
        $response = $this->act(function () use ($save, &$created) {
            return $created = $save();
        }, $message, route('asn.index'));

        return $created === null ? $response : $response->setTargetUrl(route('asn.show', $created));
    }

    /** Galat isian kembali ke formulir (halaman hasil periksa hanya menerima POST). */
    private function returningTo(string $url, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $e) {
            throw $e->redirectTo($url);
        }
    }

    private function createUrl(Request $request): string
    {
        return route('asn.create', array_filter(['number' => (string) $request->input('employee_number')]));
    }

    private function day(mixed $value): ?string
    {
        try {
            return $value ? AssignmentRules::date($value, 'on')->toDateString() : null;
        } catch (ValidationException) {
            return null;
        }
    }
}
