<?php

use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Support\KpiFixtures as K;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/* UI-KPI-01: alur lewat halaman, dua bahasa, dan karyawan tidak melihat aktual atau skor sebelum dipublikasikan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
    $this->me = K::worker();
});

afterEach(fn () => Carbon::setTestNow());

function kpiKey(): string
{
    return (string) Str::uuid();
}

/** Versi yang dibawa formulir dengan action tertentu pada halaman itu. */
function kpiPageVersion($test, string $url, string $action): string
{
    preg_match('#action="[^"]*'.preg_quote($action, '#').'".*?name="version" value="([a-f0-9]{64})"#s', $test->get($url)->assertOk()->getContent(), $m);

    return $m[1] ?? '';
}

it('runs from template to final through the pages', function () {
    $admin = K::admin();
    $this->actingAs($admin)->post('/kpi/templates', ['code' => 'SPG', 'name' => 'KPI SPG', 'key' => kpiKey()])->assertRedirect();
    $template = KpiTemplate::sole();
    $show = "/kpi/templates/{$template->id}";
    $this->get($show)->assertOk()->assertSee('KPI SPG');
    $this->post("{$show}/indicators", ['name' => 'Penjualan', 'unit' => 'unit', 'weight' => '100', 'direction' => 'higher', 'source' => 'manual', 'key' => kpiKey()])->assertSessionHasNoErrors();
    $indicator = $template->draft()->indicators->first();
    $this->get("{$show}/indicators/{$indicator->id}")->assertOk()->assertSee('Penjualan');
    $this->post("{$show}/activate", ['reason' => 'Siap dipakai', 'version' => kpiPageVersion($this, $show, "{$show}/activate"), 'key' => kpiKey()])->assertSessionHasNoErrors();
    expect($template->fresh()->status)->toBe('active');
    $this->get('/kpi/templates')->assertOk()->assertSee('SPG');

    $this->get("/kpi/assign?template={$template->id}&period=2026-11")->assertOk()->assertSee($this->me['employee']->employee_number)->assertSee('Penjualan');
    $this->post('/kpi/assign', ['template_id' => $template->id, 'period' => '2026-11', 'employee_ids' => [$this->me['employee']->id], 'targets' => [$indicator->id => '200'], 'key' => kpiKey()])->assertSessionHasNoErrors();
    $assessment = KpiAssessment::sole();
    $page = "/kpi/{$assessment->id}";
    K::closePeriod();
    $this->post("{$page}/indicators/{$indicator->id}/input", ['kind' => 'actual', 'value' => '150', 'note' => 'Rekap toko', 'version' => kpiPageVersion($this, $page, "{$page}/indicators/{$indicator->id}/input"), 'key' => kpiKey()])->assertSessionHasNoErrors();
    $this->post("{$page}/calculate", ['version' => kpiPageVersion($this, $page, "{$page}/calculate"), 'key' => kpiKey()])->assertSessionHasNoErrors();
    $this->get($page)->assertOk()->assertSee('75,00')->assertSee('Rekap toko');
    $this->post("{$page}/submit", ['version' => kpiPageVersion($this, $page, "{$page}/submit"), 'key' => kpiKey()])->assertSessionHasNoErrors();

    $reviewer = K::reviewer();
    $this->actingAs($reviewer)->post("{$page}/review", ['decision' => 'approve', 'version' => kpiPageVersion($this, $page, "{$page}/review"), 'key' => kpiKey()])->assertSessionHasNoErrors();
    expect($assessment->fresh()->getAttribute('status'))->toBe('final');
    $this->get('/kpi?period=2026-11')->assertOk()->assertSee('75,00')->assertSee($this->me['employee']->full_name);
    $this->get('/kpi?period=2026-12')->assertOk()->assertSee(__('common.ui.empty_no_results_title'));
});

it('shows the employee targets and weights but never actuals or scores', function () {
    $assessment = K::ready($this->me, 73);
    K::submit($assessment);
    K::review($assessment);

    $this->actingAs($this->me['user'])->get('/employee/kpi')->assertOk()->assertSee('November 2026')->assertDontSee('73,00');
    $this->get("/employee/kpi/{$assessment->id}")->assertOk()->assertSee('Indikator 1')->assertSee('100')->assertSee(__('kpi::kpi.ui.published_later'))
        ->assertDontSee('73,00')->assertDontSee('Dari catatan penjualan');
});

it('hides actuals and scores from a manager looking at their own assessment', function () {
    $assessment = K::ready($this->me, 73);
    Rbac::grant($this->me['user'], Rbac::role('own-mgmt', ['PORTAL.management', 'KPI.view', 'KPI.calculate', 'KPI.review']));

    $this->actingAs($this->me['user'])->get("/kpi/{$assessment->id}")->assertOk()->assertSee(__('kpi::kpi.ui.own_hidden'))->assertDontSee('73,00')->assertDontSee('Dari catatan penjualan');
    $this->get('/kpi')->assertOk()->assertDontSee('73,00');
});

it('renders in English and marks an unfinished result as incomplete, not zero', function () {
    $assessment = K::assign($this->me, K::template());
    K::calculate($assessment);
    $admin = K::admin();
    $admin->forceFill(['locale' => 'en'])->save();

    $this->actingAs($admin)->get("/kpi/{$assessment->id}")->assertOk()->assertSee('Incomplete')->assertSee('The period has not ended')->assertDontSee('0.00');
    $this->get('/kpi')->assertOk()->assertSee('Incomplete')->assertDontSee('0.00');
});

it('offers no review buttons to someone who contributed to the result', function () {
    $both = O::user(['KPI.view', 'KPI.calculate', 'KPI.submit', 'KPI.review']);
    $assessment = K::assign($this->me, K::template());
    K::closePeriod();
    K::input($assessment, 0, 80, actor: $both);
    K::calculate($assessment);
    K::submit($assessment);

    $this->actingAs($both)->get("/kpi/{$assessment->id}")->assertOk()->assertSee(__('kpi::kpi.ui.author_cannot_review'))->assertDontSee(__('kpi::kpi.ui.approve'));
});
