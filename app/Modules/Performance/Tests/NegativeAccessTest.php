<?php

use App\Modules\Performance\Models\PerformanceReview;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AttendanceFixtures;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\PerformanceFixtures as P;

/*
| Akses negatif PER (template NegativeAccess):
|  ROLE : tanpa PER.view ditolak (403); pelihat tidak membuat, mengirim, mereview, menyetujui, mempublikasikan, atau merevisi; karyawan tidak membuka Management;
|  SCOPE: penilaian dan bukti di luar scope = 404, daftar tidak menyebut nama; milik orang lain di portal = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; bukti tanpa tanda tangan ditolak; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $worker = P::worker();
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    $intruder = P::worker();
    $review = P::create([P::finalKpi($worker)]);
    P::submit($review);
    P::assess($review, ['evidence' => AttendanceFixtures::selfie()]);
    $version = $review->fresh()->current();
    [$r, $v, $x] = [$review->id, $version->id, str_repeat('a', 64)];
    $nobody = O::user([]);
    $viewer = P::viewer();
    $all = ['PER.view', 'PER.assign', 'PER.submit', 'PER.review', 'PER.approve', 'PER.publish'];
    $scoped = O::user($all, [['site', $intruder['slot']['site']->id]]);
    $employee = $intruder['user'];
    $unchanged = fn () => expect(PerformanceReview::count())->toBe(1)->and($review->fresh()->getAttribute('status'))->toBe('reviewed')->and($review->fresh()->revision)->toBe(1);
    $signed = URL::temporarySignedRoute('per.evidence', now()->addMinutes(5), ['review' => $r, 'version' => $v]);

    $base = ['version' => $x, 'key' => 'n1', 'reason' => 'x'];
    $posts = [
        "/performance/{$r}/submit" => $base, "/performance/{$r}/assessment" => $base + ['intent' => 'send', 'manual_score' => '1'], "/performance/{$r}/decide" => $base + ['decision' => 'approve'],
        "/performance/{$r}/publish" => $base, "/performance/{$r}/revise" => $base,
    ];
    $cases = [];

    foreach (['/performance', "/performance/{$r}", '/performance/create', $signed] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach ($posts + ['/performance/create' => ['assessment_ids' => [$review->kpi_assessment_id], 'key' => 'n2']] as $url => $payload) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $payload, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $employee, 403, $payload, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $payload, $unchanged);
    }

    foreach ($posts as $url => $payload) {
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $payload, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/performance/create', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', $signed, fn () => $viewer, 403), // melihat bukan mengunduh bukti
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/performance/{$r}/evidence/{$v}", fn () => P::hr(), 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/performance', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/performance/{$r}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $signed, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/performance/{$r}", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/performance/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/employee/performance/{$r}", null, 302),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($scoped)->get('/performance')->assertOk()->assertDontSee('Nama Rahasia');
    $this->actingAs(P::hr())->get($signed)->assertOk();
    expect(AuditLog::where('action', 'performance.evidence.viewed')->sole()->critical)->toBeTrue();
});

it('has no DELETE route for performance reviews', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'performance') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
