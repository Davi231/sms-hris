<?php

use App\Modules\Work\Models\WorkReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\WorkFixtures as F;

/*
| Akses negatif WRK (template NegativeAccess):
|  ROLE : tanpa WRK.view ditolak (403); pelihat tidak mereview atau mengekspor; karyawan tidak membuka Management;
|  SCOPE: laporan dan foto di luar scope = 404, daftar dan ekspor tidak menyebut nama (UAT-WRK: supervisor hanya site sendiri); milik orang lain = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; foto tanpa tanda tangan ditolak; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = AssignmentFixtures::slot();
    $worker = F::worker(['name' => 'Site Rahasia']);
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    $intruder = F::worker();
    $report = F::submitted($worker);
    $photo = $report->current()->photos->first();
    $nobody = O::user([]);
    $viewer = F::viewer();
    $scoped = O::user(['WRK.view', 'WRK.review', 'WRK.export'], [['site', $mine['site']->id]]);
    $employee = $intruder['user'];
    $unchanged = fn () => expect(WorkReport::count())->toBe(1)->and($report->fresh()->getAttribute('status'))->toBe('in_review')->and($report->fresh()->revision)->toBe(1);

    $signed = URL::temporarySignedRoute('wrk.photo', now()->addMinutes(5), ['report' => $report->id, 'photo' => $photo->id]);
    $own = URL::temporarySignedRoute('wrk.mine.photo', now()->addMinutes(5), ['report' => $report->id, 'photo' => $photo->id]);
    [$r, $x] = [$report->id, str_repeat('a', 64)];
    $review = ['decision' => 'approve', 'version' => $x, 'key' => 'n1'];
    $save = ['template_id' => $worker['template']->id, 'work_date' => S::day(), 'answers' => ['catatan' => 'x'], 'intent' => 'save', 'version' => $x, 'key' => 'n2'];

    $cases = [];
    foreach (['/work-reports', "/work-reports/{$r}", '/work-reports/export', $signed] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/work-reports/export', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/work-reports/{$r}/review", fn () => $viewer, 403, $review, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/work-reports/{$r}/review", fn () => $employee, 403, $review, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/work-reports/{$r}/review", null, 302, $review, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/employee/work-reports', null, 302, $save, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/work-reports/{$r}/photos/{$photo->id}", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/work-reports', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/work-reports/{$r}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $signed, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/work-reports/{$r}/review", fn () => $scoped, 404, $review, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/work-reports/{$r}", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $own, fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/work-reports/{$r}", fn () => $employee, 404, $save, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/work-reports/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($scoped)->get('/work-reports')->assertOk()->assertDontSee('Nama Rahasia')->assertDontSee('Site Rahasia');
    expect($this->actingAs($scoped)->get('/work-reports/export')->assertOk()->streamedContent())->not->toContain('Nama Rahasia');
});

it('has no DELETE route for work reports', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'work-reports') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
