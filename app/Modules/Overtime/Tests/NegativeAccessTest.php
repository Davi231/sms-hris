<?php

use App\Modules\Overtime\Actions\ExportOvertime;
use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\OvertimeFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| Akses negatif OVT (template NegativeAccess):
|  ROLE : tanpa OVT.view ditolak (403); pelihat tidak merealisasi, memverifikasi, membatalkan, atau mengekspor; payroll tidak memverifikasi;
|         pemeriksa tidak mengekspor; karyawan tidak membuka Management;
|  SCOPE: permintaan, bukti, dan batch ekspor di luar scope = 404; daftar tidak menyebut nama; karyawan lain tidak membuka milik orang;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; bukti tanpa tanda tangan ditolak; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = AssignmentFixtures::slot();
    $worker = F::worker();
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    $intruder = F::worker();

    $verified = F::approved($worker, -1, '16:00', '17:00');
    $realized = F::approved($worker, 0, '09:00', '12:00');
    $returned = F::request($worker, 1);
    F::decide($returned, 'return');
    $pending = F::request($worker, 2);
    Carbon::setTestNow('2026-11-02 08:00:00');
    F::realize($verified, $worker['user'], ['start_time' => '16:00', 'end_time' => '17:00', 'evidence' => A::selfie()]);
    F::verify($verified);
    F::realize($realized, $worker['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie()]);
    $exporter = F::payroll();
    $batch = app(ExportOvertime::class)->handle($exporter, ['from' => S::day(-7), 'to' => S::day(0)], 'neg-batch');
    $second = F::approved($worker, -1, '18:00', '19:00');
    F::realize($second, $worker['user'], ['start_time' => '18:00', 'end_time' => '19:00', 'evidence' => A::selfie()]);
    F::verify($second);

    $nobody = O::user([]);
    $viewer = F::viewer();
    $supervisor = F::supervisor();
    $employee = $intruder['user'];
    $scoped = O::user(['OVT.view', 'OVT.review', 'OVT.export'], [['site', $mine['site']->id]]);
    $snapshot = fn () => OvertimeRequest::orderBy('id')->get()->map(fn (OvertimeRequest $r) => [$r->getAttribute('status'), $r->actual_source, $r->verified_minutes, $r->export_id, $r->planned_minutes])->all();
    $before = $snapshot();
    $unchanged = fn () => expect($snapshot())->toBe($before)->and(OvertimeExport::count())->toBe(1);

    [$p, $z, $r, $v] = [$pending->id, $realized->id, $returned->id, $second->id];
    $evidence = URL::temporarySignedRoute('ovt.evidence', now()->addMinutes(5), ['overtime' => $z]);
    $why = ['reason' => 'percobaan', 'key' => 'n1'];
    $requestForm = ['work_date' => S::day(3), 'start_time' => '16:00', 'end_time' => '17:00', 'reason' => 'x', 'key' => 'n2'];
    $realize = ['start_time' => '09:00', 'end_time' => '10:00', 'key' => 'n3'];
    $verify = ['decision' => 'verify', 'extra_minutes' => 0, 'version' => str_repeat('a', 64), 'key' => 'n4'];
    $export = ['from' => S::day(-7), 'to' => S::day(0), 'key' => 'n5'];

    $cases = [];
    foreach (['/overtime', "/overtime/requests/{$p}", '/overtime/export', "/overtime/export/{$batch->id}", $evidence] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    $posts = [["/overtime/requests/{$z}/realize", $realize], ["/overtime/requests/{$z}/verify", $verify], ["/overtime/requests/{$v}/cancel", $why], ['/overtime/export', $export]];

    foreach ($posts as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $nobody, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $employee, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $data, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/overtime/export', fn () => $supervisor, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/overtime/export', fn () => $supervisor, 403, $export, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/overtime/requests/{$z}/verify", fn () => $exporter, 403, $verify, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/overtime/requests/{$z}/evidence", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/employee/overtime', null, 302, $requestForm, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/overtime', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/overtime/requests/{$p}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $evidence, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/overtime/requests/{$z}/realize", fn () => $scoped, 404, $realize, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/overtime/requests/{$z}/verify", fn () => $scoped, 404, $verify, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/overtime/requests/{$v}/cancel", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/overtime/export', fn () => $scoped, 302, $export, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/overtime/export/{$batch->id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/overtime/requests/{$r}/edit", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/overtime/requests/{$z}/realize", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/overtime/requests/{$r}", fn () => $employee, 404, $requestForm + ['version' => str_repeat('a', 64)], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/overtime/requests/{$z}/realize", fn () => $employee, 404, $realize, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/overtime/requests/{$p}/cancel", fn () => $employee, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/overtime/requests/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    foreach (['/overtime', '/overtime/export?from=2026-10-01&to=2026-11-30'] as $url) {
        $this->actingAs($scoped)->get($url)->assertOk()->assertDontSee('Nama Rahasia')->assertDontSee("/overtime/export/{$batch->id}");
    }
});

it('has no DELETE route for overtime', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'overtime') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
