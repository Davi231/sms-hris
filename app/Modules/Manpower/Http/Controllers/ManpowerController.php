<?php

namespace App\Modules\Manpower\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assignment\AssignmentScope;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Manpower\Actions\CancelManpowerRequest;
use App\Modules\Manpower\Actions\CloseManpowerRequest;
use App\Modules\Manpower\Actions\CreateReplacement;
use App\Modules\Manpower\Actions\LinkFill;
use App\Modules\Manpower\Actions\SaveManpowerRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Manpower\Actions\UnlinkFill;
use App\Modules\Manpower\FillReader;
use App\Modules\Manpower\FulfillmentReader;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerScope;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** UI-MAN-01 (`/manpower`). Daftar dibatasi scope (ManpowerScope); objek atau tujuan di luar scope = 404, tanpa izin = 403. Semua perubahan lewat Action. */
class ManpowerController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ManpowerAccess $access, private readonly ManpowerScope $scope, private readonly PositionNames $positions, private readonly FillReader $fills) {}

    public function index(Request $request, FulfillmentReader $reader)
    {
        $tab = $request->query('tab') === 'requests' ? 'requests' : 'fulfillment';
        $shared = [
            'tab' => $tab, 'project' => (int) $request->query('project', 0), 'position' => (int) $request->query('position', 0),
            'canCreate' => Access::allows('MAN.manage') || Access::allows('MAN.submit'),
        ];

        return view('man::index', $shared + ($tab === 'requests' ? $this->requests($request, $shared) : $this->fulfillment($request, $reader, $shared)));
    }

    public function show(Request $request, ManpowerRequest $manpower, AssignmentScope $assignments)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('MAN.view', $manpower);
        $manpower->load(['project.client', 'site', 'parent', 'replacements', 'changes']);
        $progress = $this->fills->progress($manpower);
        $links = ManpowerFill::query()->where('request_id', $manpower->id)->whereNull('unlinked_at')->with(['assignment.employee', 'assignment.site'])->orderBy('id')->get();
        $visible = $assignments->apply(Assignment::query()->whereIn('assignments.id', $links->pluck('assignment_id')), $user, 'ASN.view')->pluck('assignments.id')->all();
        $canWrite = $this->access->canWrite($user, $manpower);
        $status = $manpower->getAttribute('status');
        $reserved = $status === 'approved' ? $this->fills->linked($manpower)->withStatus('open')->distinct()->count('employee_id') : 0;

        return view('man::show', [
            'request' => $manpower, 'progress' => $progress, 'links' => $links, 'visible' => $visible, 'canWrite' => $canWrite,
            'canClose' => $status === 'approved' && Access::allows('MAN.manage', $manpower),
            'editable' => $canWrite && in_array($status, ['draft', 'returned'], true),
            'isCreator' => $manpower->creatorId() === $user->getKey(),
            // Kandidat tautan: penempatan cocok yang boleh dilihat pelaku dan belum tertaut ke permintaan mana pun.
            'candidates' => $canWrite && $status === 'approved' && $reserved < $progress['required']
                ? $assignments->apply(Assignment::query(), $user, 'ASN.view')->with(['employee', 'site'])->whereNull('cancelled_at')
                    ->where('project_id', $manpower->project_id)->where('position_id', $manpower->position_id)
                    ->when($manpower->site_id, fn ($q) => $q->where('site_id', $manpower->site_id))
                    ->whereDate('end_date', '>=', $manpower->target_date->toDateString())
                    ->whereNotIn('assignments.id', ManpowerFill::query()->whereNull('unlinked_at')->select('assignment_id'))
                    ->orderBy('start_date')->limit(50)->get()
                : collect(),
            'needing' => $status === 'approved' || $status === 'closed' ? $this->fills->needingReplacement($manpower)->pluck('id')->all() : [],
            'replacedBy' => $manpower->replacements->whereNotIn('status', ManpowerRequest::DEAD)->keyBy('replaced_assignment_id'),
            'position' => $this->positions->for([$manpower->position_id])->get($manpower->position_id),
            'positions' => $this->activePositions(), 'destinations' => $canWrite ? $this->destinations($user) : collect(),
            'canOverfill' => Access::allows('MAN.review'),
            'actors' => User::query()->whereIn('id', $manpower->changes->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request)
    {
        return view('man::create', ['destinations' => $this->destinations($request->user()), 'positions' => $this->activePositions(), 'canOverfill' => Access::allows('MAN.review')]);
    }

    public function store(Request $request, SaveManpowerRequest $save): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), new ManpowerRequest($this->destination($request)));
        $data = $this->payload($request);
        $created = null;
        $response = $this->act(function () use ($request, $save, $data, &$created) {
            return $created = $save->handle($request->user(), null, $data, $data['key']);
        }, 'man::man.ui.saved_ok', route('man.index', ['tab' => 'requests']));

        return $created === null ? $response : $response->setTargetUrl(route('man.show', $created));
    }

    public function update(Request $request, ManpowerRequest $manpower, SaveManpowerRequest $save): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);

        if ($manpower->type !== 'replacement') {
            $this->access->authorizeWrite($request->user(), new ManpowerRequest($this->destination($request)));
            $data = $this->payload($request);
        } else {
            $data = $request->validate(['target_date' => ['required', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500'], 'overfill_reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        }

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $manpower, $data, $data['key'], $version), 'man::man.ui.saved_ok', route('man.show', $manpower));
    }

    public function submit(Request $request, ManpowerRequest $manpower, SubmitManpowerRequest $submit): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $submit->handle($request->user(), $manpower, $data['key']), 'man::man.ui.submitted_ok', route('man.show', $manpower));
    }

    public function cancel(Request $request, ManpowerRequest $manpower, CancelManpowerRequest $cancel): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);
        $data = $this->reasoned($request);

        return $this->act(fn () => $cancel->handle($request->user(), $manpower, $data['reason'] ?? null, $data['key']), 'man::man.ui.cancelled_ok', route('man.show', $manpower));
    }

    public function close(Request $request, ManpowerRequest $manpower, CloseManpowerRequest $close): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('MAN.manage', $manpower);
        $data = $this->reasoned($request);

        return $this->act(fn () => $close->handle($request->user(), $manpower, $data['reason'] ?? null, $data['key']), 'man::man.ui.closed_ok', route('man.show', $manpower));
    }

    public function link(Request $request, ManpowerRequest $manpower, LinkFill $link): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);
        $data = $request->validate(['assignment_id' => ['required', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $link->handle($request->user(), $manpower, (int) $data['assignment_id'], $data['key']), 'man::man.ui.linked_ok', route('man.show', $manpower));
    }

    public function unlink(Request $request, ManpowerRequest $manpower, int $fill, UnlinkFill $unlink): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);
        $row = ManpowerFill::query()->where('request_id', $manpower->id)->findOrFail($fill); // tautan permintaan lain tidak terjangkau lewat permintaan ini
        $data = $this->reasoned($request);

        return $this->act(fn () => $unlink->handle($request->user(), $row, $data['reason'] ?? null, $data['key']), 'man::man.ui.unlinked_ok', route('man.show', $manpower));
    }

    public function replace(Request $request, ManpowerRequest $manpower, CreateReplacement $replace): RedirectResponse
    {
        $this->access->authorizeWrite($request->user(), $manpower);
        $data = $request->validate(['assignment_id' => ['required', 'integer'], 'target_date' => ['required', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500'],
            'overfill_reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $replace->handle($request->user(), $manpower, (int) $data['assignment_id'], $data, $data['key']), 'man::man.ui.replacement_ok', route('man.show', $manpower));
    }

    /** @param array{project: int, position: int} $filters @return array<string, mixed> */
    private function requests(Request $request, array $filters): array
    {
        $status = in_array($request->query('status'), ManpowerRequest::STATUSES, true) ? $request->query('status') : '';
        $visible = fn () => $this->scope->apply(ManpowerRequest::query(), $request->user(), 'MAN.view');
        $rows = $visible()->with(['project', 'site'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($filters['project'] > 0, fn ($q) => $q->where('project_id', $filters['project']))
            ->when($filters['position'] > 0, fn ($q) => $q->where('position_id', $filters['position']))
            ->orderByDesc('id')->paginate(15)->withPath($request->url())->appends($request->query());

        return [
            'status' => $status, 'on' => '', 'rows' => $rows, 'filtered' => $status !== '' || $filters['project'] > 0 || $filters['position'] > 0,
            'progress' => $rows->getCollection()->mapWithKeys(fn (ManpowerRequest $r) => [$r->id => $this->fills->progress($r)]),
            'projectFilter' => Project::query()->whereIn('id', $visible()->select('project_id'))->orderBy('name')->pluck('name', 'id'),
            'positionFilter' => $this->positions->for($visible()->distinct()->pluck('position_id')->all()),
            'positionNames' => $this->positions->for($rows->getCollection()->pluck('position_id')->all()),
        ];
    }

    /** @param array{project: int, position: int} $filters @return array<string, mixed> */
    private function fulfillment(Request $request, FulfillmentReader $reader, array $filters): array
    {
        $on = $this->date($request->query('on'));
        $refs = $this->scope->refs($request->user(), 'MAN.view');
        $sites = $refs === null ? [] : array_map('intval', array_merge($refs['site'], Site::query()->whereIn('region_id', $refs['region'])->pluck('id')->all()));

        $visible = fn () => Project::query()->whereIn('status', Project::RUNNING)->when($refs !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', $refs['project'])
            ->orWhereIn('id', ProjectSite::query()->whereIn('site_id', $sites)->where('is_active', true)->select('project_id'))));
        $position = $filters['position'];
        $projects = $visible()
            ->when($filters['project'] > 0, fn ($q) => $q->where('id', $filters['project']))
            ->when($position > 0, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', ProjectQuota::query()->where('position_id', $position)->select('project_id'))
                ->orWhereIn('id', Assignment::query()->where('position_id', $position)->select('project_id'))
                ->orWhereIn('id', ManpowerRequest::query()->where('position_id', $position)->select('project_id'))))
            ->with('client')->orderBy('name')->paginate(10)->withPath($request->url())->appends($request->query());

        $lines = $projects->getCollection()->mapWithKeys(fn (Project $p) => [$p->id => $reader->lines($p, $on ?? BusinessDate::today())
            ->when($position > 0, fn (Collection $c) => $c->where('position_id', $position))
            // Scope site/wilayah hanya melihat baris sitenya; angka "semua site" butuh scope proyek atau perusahaan.
            ->when($refs !== null && ! in_array($p->id, $refs['project'], false), fn (Collection $c) => $c->filter(fn (array $l) => $l['site_id'] !== null && in_array($l['site_id'], $sites, true)))
            ->values()]);
        $all = $lines->flatten(1);

        return [
            'status' => '', 'on' => $on ?? '', 'rows' => $projects, 'lines' => $lines, 'filtered' => $filters['project'] > 0 || $position > 0 || $on !== null,
            'projectFilter' => $visible()->orderBy('name')->pluck('name', 'id'),
            'positionFilter' => $this->positions->for(ProjectQuota::query()->whereIn('project_id', $visible()->select('id'))->distinct()->pluck('position_id')->all()),
            'positionNames' => $this->positions->for($all->pluck('position_id')->unique()->all()),
            'siteNames' => Site::query()->whereIn('id', $all->pluck('site_id')->filter()->unique())->pluck('name', 'id'),
        ];
    }

    /** Pasangan proyek Aktif dan site dalam scope tulis pengguna; "proyek:0" = semua site. @return Collection<string, string> */
    private function destinations(User $user): Collection
    {
        $projects = Project::query()->where('status', 'active')->orderBy('name')->get();
        $links = ProjectSite::query()->where('is_active', true)->whereIn('project_id', $projects->pluck('id'))->get()->groupBy('project_id');
        $sites = Site::query()->where('status', 'active')->whereIn('id', $links->flatten()->pluck('site_id'))->get()->keyBy('id');

        return $projects->flatMap(function (Project $project) use ($user, $links, $sites) {
            $options = [];

            if ($this->access->canWrite($user, new ManpowerRequest(['project_id' => $project->id]))) {
                $options[$project->id.':0'] = $project->name.' — '.__('man::man.ui.all_sites');
            }

            foreach ($links->get($project->id, collect()) as $link) {
                $site = $sites->get($link->site_id);

                if ($site !== null && $this->access->canWrite($user, (new ManpowerRequest(['project_id' => $project->id, 'site_id' => $site->id]))->setRelation('site', $site))) {
                    $options[$project->id.':'.$site->id] = $project->name.' — '.$site->name;
                }
            }

            return $options;
        });
    }

    private function activePositions(): Collection
    {
        return app(OrgGraph::class)->positionsOn(BusinessDate::now())->filter(fn ($p) => $p->is_active)->sortBy('name');
    }

    /** @return array{project_id: int, site_id: ?int} */
    private function destination(Request $request): array
    {
        preg_match('/^(\d{1,18}):(\d{1,18})$/', (string) $request->input('slot'), $m);

        return ['project_id' => (int) ($m[1] ?? 0), 'site_id' => ((int) ($m[2] ?? 0)) ?: null];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $data = $request->validate(['slot' => ['required', 'regex:/^\d{1,18}:\d{1,18}$/'], 'position_id' => ['required', 'integer'], 'quantity' => ['required', 'integer'],
            'target_date' => ['required', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500'], 'overfill_reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $data + $this->destination($request);
    }

    /** @return array{reason?: ?string, key: string} */
    private function reasoned(Request $request): array
    {
        return $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
