<?php

namespace App\Modules\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Site\Actions\SaveRegion;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\SiteScope;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Master wilayah (`/sites/regions`). Mengubah wilayah hanya untuk scope company; daftar mengikuti scope lihat. */
class RegionController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, SiteScope $scope, AccessEvaluator $evaluator)
    {
        $grants = collect($evaluator->grantsFor($request->user(), 'SITE.view'))->flatMap(fn ($g) => $g->scopes);
        $company = $grants->contains(fn ($s) => $s['type'] === ScopeType::Company);

        $regions = Region::query()
            ->when(! $company, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', $grants->where('type', ScopeType::Region)->pluck('ref')->all())
                ->orWhereIn('id', $scope->apply(Site::query(), $request->user(), 'SITE.view')->select('region_id'))))
            ->withCount('sites')->orderBy('code')->get();

        return view('site::regions', ['regions' => $regions, 'canManage' => Access::allows('SITE.manage', new SimulatedResource)]);
    }

    public function store(Request $request, SaveRegion $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('SITE.manage', new SimulatedResource);
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:100'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'site::site.ui.region_saved_ok', route('site.regions'));
    }

    public function update(Request $request, Region $region, SaveRegion $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('SITE.manage', new SimulatedResource);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'is_active' => ['required', 'boolean'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $region, ['name' => $data['name'], 'is_active' => (bool) $data['is_active']], $data['key'], $version), 'site::site.ui.region_saved_ok', route('site.regions'));
    }
}
