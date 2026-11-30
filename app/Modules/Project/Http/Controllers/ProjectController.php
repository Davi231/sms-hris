<?php

namespace App\Modules\Project\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Actions\CloseProject;
use App\Modules\Project\Actions\LinkProjectSite;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\StartClosing;
use App\Modules\Project\Actions\SubmitProject;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Project\ProjectScope;
use App\Modules\Project\QuotaReader;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/** UI-PRO-01 (`/projects`, portal Management). Daftar dibatasi scope (ProjectScope); objek di luar scope = 404, tanpa izin = 403. Semua perubahan lewat Action. */
class ProjectController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ProjectIntegrations $integrations) {}

    public function index(Request $request, ProjectScope $scope, QuotaReader $quotas, OrgGraph $graph)
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['draft', 'in_review', 'returned', 'rejected', 'active', 'closing', 'closed'], true) ? $request->query('status') : '';
        $client = (int) $request->query('client', 0);
        $service = (int) $request->query('service', 0);
        $on = $this->date($request->query('on'));
        $site = (int) $request->query('site', 0);
        $directory = $this->integrations->siteDirectory();
        $like = '%'.addcslashes($search, '%_\\').'%';
        $visible = fn () => $scope->apply(Project::query(), $request->user(), 'PRO.view');

        $rows = $visible()->with(['client', 'serviceType', 'pic'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($client > 0, fn ($q) => $q->where('client_id', $client))
            ->when($service > 0, fn ($q) => $q->where('service_type_id', $service))
            ->when($site > 0, fn ($q) => $q->whereHas('sites', fn ($s) => $s->where('site_id', $site)->where('is_active', true)))
            ->when($on !== null, fn ($q) => $q->whereDate('start_date', '<=', $on->toDateString())->whereDate('end_date', '>=', $on->toDateString()))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('code')->paginate(15)->withPath($request->url())->appends($request->query());

        $canCreate = Access::allows('PRO.manage', new SimulatedResource); // proyek baru: hanya scope company

        // Kebutuhan tenaga per baris = kuota disahkan yang berlaku hari ini (tanpa penjumlahan: agregasi semua-site vs per-site belum diputuskan).
        $positions = $graph->positionsOn(BusinessDate::now());
        $needs = $rows->getCollection()->mapWithKeys(fn (Project $p) => [$p->id => $quotas->linesOn($p->id, BusinessDate::now())->values()
            ->map(fn (ProjectQuota $q) => ['position' => $positions->get($q->position_id)?->name ?? '–', 'quota' => $q->quota])->all()]);

        return view('pro::index', [
            'needs' => $needs, 'site' => $site,
            // Filter site: hanya site yang tertaut pada proyek yang boleh dilihat.
            'siteFilter' => $directory?->names(ProjectSite::query()->where('is_active', true)->whereIn('project_id', $visible()->select('projects.id'))->distinct()->pluck('site_id')->map(fn ($id) => (int) $id)->all()) ?? [],
            // Filter layanan: semua jenis (termasuk yang nonaktif, karena proyek lama tetap memakainya).
            'serviceFilter' => ServiceType::query()->orderBy('service_group')->orderBy('name')->get()->groupBy('service_group'),
            'rows' => $rows, 'search' => $search, 'status' => $status, 'client' => $client, 'service' => $service, 'on' => $on?->toDateString() ?? '',
            // Pilihan klien hanya dari proyek yang boleh dilihat; semua klien Aktif hanya untuk pembuat proyek.
            'clients' => Client::query()->whereIn('id', $visible()->select('client_id'))->orderBy('name')->pluck('name', 'id'),
            'canCreate' => $canCreate,
            'activeClients' => $canCreate ? Client::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id') : collect(),
            'serviceTypes' => ServiceType::query()->where('is_active', true)->orderBy('service_group')->orderBy('name')->get()->groupBy('service_group'),
        ]);
    }

    public function show(Request $request, Project $project, QuotaReader $quotas, OrgGraph $graph)
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $tab = in_array($request->query('tab'), ['quotas', 'sites', 'history'], true) ? $request->query('tab') : 'profile';
        $on = BusinessDate::now();
        $directory = $this->integrations->siteDirectory();
        $positions = $graph->positionsOn($on);
        $project->load(['client', 'serviceType', 'pic', 'sites', 'quotas', 'changes']);

        return view('pro::show', [
            'project' => $project, 'tab' => $tab, 'canManage' => Access::allows('PRO.manage', $project),
            'blockers' => $this->integrations->blockers($project->id),
            'directory' => $directory, 'siteOptions' => $directory?->options($on, $request->user()) ?? [],
            'siteName' => fn (int $id) => $directory?->name($id) ?? __('pro::pro.ui.site_number', ['id' => $id]),
            'current' => $quotas->linesOn($project->id, $on),
            'positionName' => fn (int $id) => $positions->get($id)?->name ?? OrgPosition::query()->find($id)?->code ?? '–',
            'positionOptions' => $positions->filter(fn ($p) => $p->is_active)->sortBy('name'),
            'serviceTypes' => ServiceType::query()->where('is_active', true)->orderBy('service_group')->orderBy('name')->get()->groupBy('service_group'),
            'actors' => User::query()->whereIn('id', $project->changes->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, SaveProject $save): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:150'], 'client_id' => ['required', 'integer'], 'service_type_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'], 'end_date' => ['required', 'date'], 'pic_email' => ['nullable', 'email', 'max:190'], 'key' => ['required', 'string', 'max:100']]);
        $data['pic_user_id'] = $this->pic($data['pic_email'] ?? null);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'pro::pro.ui.created_ok', route('pro.index'));
    }

    public function update(Request $request, Project $project, SaveProject $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:150'], 'client_id' => ['nullable', 'integer'], 'service_type_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date'], 'pic_email' => ['nullable', 'email', 'max:190'], 'key' => ['required', 'string', 'max:100']]);
        $fields = array_filter(array_diff_key($data, ['pic_email' => 1, 'key' => 1]), fn ($v) => $v !== null);

        if ($request->has('pic_email')) {
            $fields['pic_user_id'] = $this->pic($data['pic_email'] ?? null);
        }

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $project, $fields, $data['key'], $version), 'pro::pro.ui.saved_ok', route('pro.show', $project));
    }

    public function submit(Request $request, Project $project, SubmitProject $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $submit->handle($request->user(), $project, $data['key']), 'pro::pro.ui.submitted_ok', route('pro.show', $project));
    }

    public function startClosing(Request $request, Project $project, StartClosing $closing): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $closing->handle($request->user(), $project, $data['reason'], $data['key']), 'pro::pro.ui.closing_ok', route('pro.show', $project));
    }

    public function close(Request $request, Project $project, CloseProject $close): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $close->handle($request->user(), $project, $data['reason'], $request->boolean('acknowledge'), $data['key']), 'pro::pro.ui.closed_ok', route('pro.show', $project));
    }

    public function linkSite(Request $request, Project $project, LinkProjectSite $link): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['site_id' => ['required', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $link->handle($request->user(), $project, (int) $data['site_id'], $data['key']), 'pro::pro.ui.site_linked_ok', route('pro.show', [$project, 'tab' => 'sites']));
    }

    public function unlinkSite(Request $request, Project $project, int $site, UnlinkProjectSite $unlink): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $unlink->handle($request->user(), $project, $site, $data['key']), 'pro::pro.ui.site_unlinked_ok', route('pro.show', [$project, 'tab' => 'sites']));
    }

    public function saveQuota(Request $request, Project $project, SaveQuota $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        $data = $request->validate(['position_id' => ['required', 'integer'], 'site_id' => ['nullable', 'integer'], 'quota' => ['required', 'integer'], 'effective_from' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $project, (int) $data['position_id'], isset($data['site_id']) ? (int) $data['site_id'] : null, (int) $data['quota'], $data['effective_from'], $data['reason'] ?? null, $data['key'], $version),
            'pro::pro.ui.quota_saved_ok', route('pro.show', [$project, 'tab' => 'quotas']));
    }

    public function submitQuota(Request $request, Project $project, ProjectQuota $quota, SubmitQuota $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PRO.view', $project);
        abort_unless($quota->project_id === $project->id, 404); // kuota proyek lain tidak bisa dijangkau lewat proyek ini
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $submit->handle($request->user(), $quota, $data['key']), 'pro::pro.ui.quota_submitted_ok', route('pro.show', [$project, 'tab' => 'quotas']));
    }

    private function pic(?string $email): ?int
    {
        if ($email === null || $email === '') {
            return null;
        }

        return User::query()->where('email', $email)->first()?->id ?? throw ValidationException::withMessages(['pic_email' => __('pro::pro.errors.pic')]);
    }

    private function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
