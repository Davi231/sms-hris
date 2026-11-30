<?php

use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Report\Models\ReportExport;
use App\Modules\Report\ReportBuilder;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OrgFixtures;
use Tests\Support\PayrollFixtures as P;

beforeEach(function () {
    P::boot();
    Storage::fake('report');
    $this->a = A::worker();
    $this->b = A::worker(AssignmentFixtures::slot());
    $this->company = OrgFixtures::user(['RPT.view', 'RPT.export']);
    $this->siteA = OrgFixtures::user(['RPT.view', 'RPT.export'], [['site', $this->a['placement']->site_id]]);
});

it('sums the summary from the same filtered rows and keeps the scope', function () {
    $builder = app(ReportBuilder::class);
    $filters = $builder->filters('workforce', []);
    $all = $builder->build('workforce', $this->company, ['RPT.view'], $filters);
    $scoped = $builder->build('workforce', $this->siteA, ['RPT.view'], $filters);

    expect($all['summary']['filled'])->toBe((int) $all['rows']->sum('filled'))->toBe(2)->and($scoped['summary']['filled'])->toBe(1)
        ->and($scoped['rows'])->toHaveCount(1);
    $this->actingAs($this->siteA)->get('/reports?type=workforce')->assertOk()->assertSee('data-summary="filled" data-value="1"', false);
    $this->get('/reports?type=attendance')->assertOk();
});

it('exports with the same filters and scope, records it, and expires the file', function () {
    $this->actingAs($this->siteA)->post('/reports/exports', ['type' => 'workforce', 'date' => OrgFixtures::today(), 'key' => 'e1'])->assertRedirect();
    $export = ReportExport::query()->sole();

    expect($export->status)->toBe('ready')->and($export->row_count)->toBe(1)->and($export->filters['date'])->toBe(OrgFixtures::today());
    $csv = $this->get("/reports/exports/{$export->id}/download")->assertOk()->streamedContent();
    expect($csv)->toContain($this->a['placement']->site->name);
    expect(DB::table('audit_logs')->whereIn('action', ['rpt.export.requested', 'rpt.export.generated', 'rpt.export.downloaded'])->count())->toBe(3);

    $this->travel(25)->hours();
    $this->get("/reports/exports/{$export->id}/download")->assertStatus(410);
    Artisan::call('rpt:prune');
    expect($export->fresh()->status)->toBe('expired')->and(Storage::disk('report')->allFiles())->toBe([]);
});

it('refuses a download once access is revoked or narrowed', function () {
    $this->actingAs($this->company)->post('/reports/exports', ['type' => 'workforce', 'key' => 'e2'])->assertRedirect();
    $export = ReportExport::query()->sole();
    DB::table('assignment_scopes')->whereIn('assignment_id', RoleAssignment::query()->where('user_id', $this->company->id)->select('id'))
        ->update(['scope_type' => 'site', 'scope_ref' => $this->a['placement']->site_id]);
    app(AccessEvaluator::class)->flush();

    $this->get("/reports/exports/{$export->id}/download")->assertForbidden();
});

it('opens payroll amounts only to someone holding the payroll view and the salary field', function () {
    $plain = OrgFixtures::user(['RPT.view', 'PAY.view']);
    $salary = P::actor(['RPT.view', 'RPT.export', 'PAY.view'], ['employee.salary' => 'view']);
    P::employee();
    $period = PayrollPeriod::query()->create(['code' => 'UJI-RPT', 'type' => 'regular', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'open', 'created_by' => $salary->id, 'last_edited_by' => $salary->id]);

    $this->actingAs($plain)->get('/reports?type=payroll&period='.$period->id)->assertNotFound();
    $this->actingAs($salary)->get('/reports?type=payroll&period='.$period->id)->assertOk()->assertSee(__('common.ui.unavailable'));
});
