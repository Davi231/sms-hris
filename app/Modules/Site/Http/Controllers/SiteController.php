<?php

namespace App\Modules\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectScope;
use App\Modules\Site\Actions\ActivateSite;
use App\Modules\Site\Actions\DeactivateSite;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\Actions\SaveSite;
use App\Modules\Site\GeofenceReader;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteScope;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-SITE-01 (`/sites`). Daftar dibatasi scope (SiteScope); objek di luar scope = 404, tanpa izin = 403. Semua perubahan lewat Action. */
class SiteController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly SiteAccess $access, private readonly GeofenceReader $fences) {}

    public function index(Request $request, SiteScope $scope, AccessEvaluator $evaluator)
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['draft', 'active', 'inactive'], true) ? $request->query('status') : '';
        $mode = in_array($request->query('mode'), SiteGeofence::MODES, true) ? $request->query('mode') : '';
        $timezone = array_key_exists((string) $request->query('timezone'), Site::TIMEZONES) ? (string) $request->query('timezone') : '';
        $region = (int) $request->query('region', 0);
        $like = '%'.addcslashes($search, '%_\\').'%';
        $visible = fn () => $scope->apply(Site::query(), $request->user(), 'SITE.view');

        $rows = $visible()->with(['region', 'pic'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($region > 0, fn ($q) => $q->where('region_id', $region))
            ->when($timezone !== '', fn ($q) => $q->where('timezone', $timezone))
            // "Mode" = kebijakan yang berlaku hari ini menurut zona masing-masing site.
            ->when($mode !== '', fn ($q) => $q->where(function (Builder $w) use ($mode) {
                foreach (array_keys(Site::TIMEZONES) as $tz) {
                    $w->orWhere(fn (Builder $site) => $site->where('timezone', $tz)->whereHas('geofences', fn (Builder $g) => $g->effectiveOn(now($tz))->where('mode', $mode)));
                }
            }))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('address', 'like', $like)))
            ->orderBy('code')->paginate(15)->withPath($request->url())->appends($request->query());

        // Site baru: scope company boleh memilih wilayah mana pun (atau tanpa wilayah); scope wilayah hanya wilayahnya.
        $grants = collect($evaluator->grantsFor($request->user(), 'SITE.manage'))->flatMap(fn ($g) => $g->scopes);
        $company = $grants->contains(fn ($s) => $s['type'] === ScopeType::Company);
        $createRegions = Region::query()->where('is_active', true)
            ->when(! $company, fn ($q) => $q->whereIn('id', $grants->where('type', ScopeType::Region)->pluck('ref')->all()))
            ->orderBy('name')->pluck('name', 'id');

        return view('site::index', [
            'rows' => $rows, 'search' => $search, 'status' => $status, 'mode' => $mode, 'timezone' => $timezone, 'region' => $region,
            'fences' => $rows->getCollection()->mapWithKeys(fn (Site $s) => [$s->id => $this->fences->on($s->id, $s->today())]),
            'regionFilter' => Region::query()->whereIn('id', $visible()->select('region_id'))->orderBy('name')->pluck('name', 'id'),
            'canCreate' => $company || $createRegions->isNotEmpty(), 'companyWide' => $company, 'createRegions' => $createRegions,
        ]);
    }

    public function show(Request $request, Site $site, ProjectScope $projects)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('SITE.view', $this->access->subject($user, $site, 'SITE.view'));
        $tab = in_array($request->query('tab'), ['location', 'projects', 'history'], true) ? $request->query('tab') : 'profile';
        $site->load(['region', 'pic', 'geofences', 'changes']);
        $linked = ProjectSite::query()->where('site_id', $site->id)->where('is_active', true)->pluck('project_id');
        // Daftar dan angka mengikuti PRO.view; proyek di luar akses tidak disebut, jumlahnya pun tidak.
        $visible = fn () => $projects->apply(Project::query(), $user, 'PRO.view');
        $shown = $visible()->whereIn('projects.id', $linked)->with('client')->orderBy('code')->get();
        $canManage = Access::allows('SITE.manage', $this->access->subject($user, $site, 'SITE.manage'));
        $regions = $canManage ? $this->assignableRegions($user, $site) : collect();

        return view('site::show', [
            'site' => $site, 'tab' => $tab, 'canManage' => $canManage, 'current' => $this->fences->on($site->id, $site->today()),
            'regionOptions' => $regions, 'companyWide' => $canManage && Access::allows('SITE.manage', new SimulatedResource),
            'projects' => $shown, 'projectsScoped' => ! Access::allows('PRO.view', new SimulatedResource),
            'impact' => ['projects' => $shown->count(), 'quotas' => ProjectQuota::query()->where('site_id', $site->id)->whereIn('status', ['active', 'in_review'])
                ->whereIn('project_id', $visible()->select('projects.id'))->count()],
            'actors' => User::query()->whereIn('id', $site->changes->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, SaveSite $save): RedirectResponse
    {
        $region = (int) $request->input('region_id') ?: null;
        Gate::forUser($request->user())->authorize('SITE.manage', new SimulatedResource($region ? ['region' => [$region]] : []));

        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:150'], 'address' => ['required', 'string', 'max:500'], 'timezone' => ['required', 'string', 'max:40'],
            'region_id' => ['nullable', 'integer'], 'pic_email' => ['nullable', 'email', 'max:190'], 'key' => ['required', 'string', 'max:100']]);
        $data['pic_user_id'] = $this->pic($data['pic_email'] ?? null);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'site::site.ui.created_ok', route('site.index'));
    }

    public function update(Request $request, Site $site, SaveSite $save): RedirectResponse
    {
        $this->manageable($request, $site);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:500'], 'timezone' => ['nullable', 'string', 'max:40'],
            'region_id' => ['nullable', 'integer'], 'pic_email' => ['nullable', 'email', 'max:190'], 'key' => ['required', 'string', 'max:100']]);
        $fields = array_intersect_key($data, array_flip(['name', 'address', 'timezone', 'region_id']));

        if ($request->has('pic_email')) {
            $fields['pic_user_id'] = $this->pic($data['pic_email'] ?? null);
        }

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $site, $fields, $data['key'], $version), 'site::site.ui.saved_ok', route('site.show', $site));
    }

    public function geofence(Request $request, Site $site, PublishGeofence $publish): RedirectResponse
    {
        $this->manageable($request, $site);
        // Koordinat dan radius divalidasi SiteRules (satu tempat, berlaku juga di luar HTTP).
        $data = $request->validate(['mode' => ['required', 'string', 'max:8'], 'latitude' => ['nullable'], 'longitude' => ['nullable'], 'radius_m' => ['nullable'],
            'effective_from' => ['required', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $publish->handle($request->user(), $site, $data, $data['key'], $version), 'site::site.ui.location_ok', route('site.show', [$site, 'tab' => 'location']));
    }

    public function activate(Request $request, Site $site, ActivateSite $activate): RedirectResponse
    {
        $this->manageable($request, $site);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $activate->handle($request->user(), $site, $data['reason'] ?? null, $data['key']), 'site::site.ui.activated_ok', route('site.show', $site));
    }

    public function deactivate(Request $request, Site $site, DeactivateSite $deactivate): RedirectResponse
    {
        $this->manageable($request, $site);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $deactivate->handle($request->user(), $site, $data['reason'] ?? null, $data['key']), 'site::site.ui.deactivated_ok', route('site.show', $site));
    }

    /** Di luar scope kelola = 404 (sebelum validasi isian). */
    private function manageable(Request $request, Site $site): void
    {
        Gate::forUser($request->user())->authorize('SITE.manage', $this->access->subject($request->user(), $site, 'SITE.manage'));
    }

    /** Wilayah yang boleh dipilih saat mengubah site: yang boleh dikelola pengguna, ditambah wilayah site sekarang. @return Collection<int, string> */
    private function assignableRegions(User $user, Site $site): Collection
    {
        return Region::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $site->region_id))->orderBy('name')->get()
            ->filter(fn (Region $r) => $r->id === $site->region_id || Access::allows('SITE.manage', new SimulatedResource(['region' => [$r->id]])))
            ->pluck('name', 'id');
    }

    private function pic(?string $email): ?int
    {
        if ($email === null || $email === '') {
            return null;
        }

        return User::query()->where('email', $email)->first()?->id ?? throw ValidationException::withMessages(['pic_email' => __('site::site.errors.pic')]);
    }
}
