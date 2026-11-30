<?php

use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use App\Modules\Kpi\Models\KpiTemplate;
use Illuminate\Support\Carbon;
use Tests\Support\KpiFixtures as K;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/*
| Akses negatif KPI (template NegativeAccess):
|  ROLE : tanpa KPI.view ditolak (403); pelihat tidak menyusun, menetapkan, menghitung, mengajukan, atau mereview; karyawan tidak membuka Management;
|  SCOPE: penilaian di luar scope = 404, daftar tidak menyebut nama; milik orang lain di portal = 404; peninjau berscope tidak memutuskan di luar scope;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $worker = K::worker();
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    $intruder = K::worker();
    $assessment = K::ready($worker, 80);
    K::submit($assessment);
    $template = KpiTemplate::sole();
    $indicator = K::indicatorOf($assessment);
    [$a, $t, $i, $x] = [$assessment->id, $template->id, $indicator->id, str_repeat('a', 64)];
    $nobody = O::user([]);
    $viewer = K::viewer();
    $scoped = O::user(['KPI.view', 'KPI.assign', 'KPI.calculate', 'KPI.submit', 'KPI.review'], [['site', $intruder['slot']['site']->id]]);
    $employee = $intruder['user'];
    $unchanged = fn () => expect(KpiAssessment::count())->toBe(1)->and($assessment->fresh()->getAttribute('status'))->toBe('in_review')->and(KpiResult::count())->toBe(1)
        ->and(KpiTemplate::count())->toBe(1)->and($template->fresh()->status)->toBe('active');

    $base = ['version' => $x, 'key' => 'n1', 'reason' => 'x'];
    $posts = [
        "/kpi/{$a}/calculate" => $base, "/kpi/{$a}/submit" => $base, "/kpi/{$a}/review" => $base + ['decision' => 'approve'], "/kpi/{$a}/reopen" => $base, "/kpi/{$a}/cancel" => $base,
        "/kpi/{$a}/indicators/{$i}/target" => $base + ['value' => '1', 'effective_from' => '2026-11-01'], "/kpi/{$a}/indicators/{$i}/input" => $base + ['kind' => 'actual', 'value' => '1', 'note' => 'x'],
    ];
    $company = [
        '/kpi/templates' => ['code' => 'X1', 'name' => 'X', 'key' => 'n2'], "/kpi/templates/{$t}/draft" => ['key' => 'n3'], "/kpi/templates/{$t}/retire" => $base,
        "/kpi/templates/{$t}/activate" => $base, "/kpi/templates/{$t}/indicators" => ['name' => 'x', 'weight' => '1', 'direction' => 'higher', 'source' => 'manual', 'key' => 'n4'],
        '/kpi/assign' => ['template_id' => $t, 'period' => '2027-01', 'employee_ids' => [$worker['employee']->id], 'targets' => [$i => '1'], 'key' => 'n5'],
    ];

    $cases = [];

    foreach (['/kpi', "/kpi/{$a}", '/kpi/templates', "/kpi/templates/{$t}", '/kpi/assign', '/kpi/templates/create'] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach ($posts + $company as $url => $payload) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $payload, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $employee, 403, $payload, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $payload, $unchanged);
    }

    foreach ($posts as $url => $payload) {
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $payload, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/kpi/assign', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/kpi', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/kpi/{$a}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/kpi/{$a}", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/kpi/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/employee/kpi/{$a}", null, 302),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($scoped)->get('/kpi')->assertOk()->assertDontSee('Nama Rahasia');
});

it('has no DELETE route for KPI', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'kpi') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
