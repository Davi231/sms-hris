<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\DashboardMetrics;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Site\Models\Region;
use App\Support\Portal\EmployeeHome;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Halaman tujuan portal. Dilindungi can:PORTAL.* di rute. */
class PortalController extends Controller
{
    /** Beranda Management = dasbor bila berizin DASH.view; selain itu hanya sambutan kosong (tanpa angka). */
    public function management(Request $request, DashboardMetrics $metrics)
    {
        $user = $request->user();

        if (! Gate::forUser($user)->allows('DASH.view')) {
            return view('auth::portal.management');
        }

        $filters = $metrics->filters($request->query());
        $scope = ['DASH.view'];
        $everything = $metrics->filters(['date' => $filters['date']]);

        return view('dash::overview', [
            'name' => Str::of($user->name)->trim()->before(' ')->toString(), 'filters' => $filters,
            'counts' => collect(['employees', 'sites', 'projects', 'scheduled', 'present'])->mapWithKeys(fn (string $m) => [$m => $metrics->query($m, $user, $scope, $filters)->count()])->all(),
            'distribution' => $metrics->distribution($user, $scope, $filters), 'trend' => $metrics->trend($user, $scope, $filters), 'pending' => $metrics->pending($user),
            'options' => [
                'groups' => ServiceType::GROUPS,
                'region' => Region::query()->whereIn('id', $metrics->sites($user, $scope, $everything)->select('sites.region_id'))->orderBy('name')->pluck('name', 'id')->all(),
                'project' => $metrics->projects($user, $scope, $everything)->orderBy('name')->pluck('name', 'id')->all(),
                'site' => $metrics->sites($user, $scope, $everything)->orderBy('name')->pluck('name', 'id')->all(),
            ],
            'canDrill' => Gate::forUser($user)->allows('DASH.drill_down'),
        ]);
    }

    public function employee(Request $request, EmployeeHome $home)
    {
        return view('auth::portal.employee', ['home' => $home->for($request->user())]);
    }

    public function career()
    {
        return view('auth::portal.career');
    }
}
