<?php

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Dashboard\DashboardMetrics;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OrgFixtures;

beforeEach(function () {
    A::boot();
    $this->a = A::worker();
    $this->b = A::worker(AssignmentFixtures::slot());
    $this->permissions = ['DASH.view', 'DASH.drill_down', 'DASH.export'];
    $this->company = OrgFixtures::user($this->permissions, [['company']]);
    $this->siteA = OrgFixtures::user($this->permissions, [['site', $this->a['placement']->site_id]]);
});

it('counts only what is in scope and the drill-down list matches every card', function () {
    $metrics = app(DashboardMetrics::class);
    $filters = $metrics->filters([]);
    $count = fn ($user, string $metric) => $metrics->query($metric, $user, ['DASH.view'], $filters)->count();

    expect($count($this->company, 'employees'))->toBe(2)->and($count($this->siteA, 'employees'))->toBe(1)->and($count($this->siteA, 'sites'))->toBe(1)->and($count($this->siteA, 'projects'))->toBe(1);

    // UAT-DASH: supervisor site A tidak melihat angka atau rincian site B.
    $this->actingAs($this->siteA)->get('/management')->assertOk();
    $this->get('/dashboard/employees')->assertOk()->assertSee($this->a['employee']->employee_number)->assertDontSee($this->b['employee']->employee_number)->assertSee('data-total="1"', false);
    $this->get('/dashboard/employees?site='.$this->b['placement']->site_id)->assertOk()->assertSee('data-total="0"', false);
    $csv = $this->get('/dashboard/employees/export')->assertOk()->streamedContent();
    expect($csv)->toContain($this->a['employee']->employee_number)->not->toContain($this->b['employee']->employee_number);

    foreach (['employees', 'sites', 'projects'] as $metric) {
        $this->actingAs($this->company)->get('/dashboard/'.$metric)->assertSee('data-total="'.$count($this->company, $metric).'"', false);
    }
});

it('shows attendance as unavailable without a schedule instead of zero', function () {
    $this->actingAs($this->company)->get('/management')->assertOk()->assertSee(__('common.ui.unavailable'));
    expect(AttendanceRecord::count())->toBe(0);
});

it('shows no numbers to a management user without DASH.view', function () {
    $plain = OrgFixtures::user([], [['company']]);

    $this->actingAs($plain)->get('/management')->assertOk()->assertDontSee(__('dash::dash.metric.employees'));
});
