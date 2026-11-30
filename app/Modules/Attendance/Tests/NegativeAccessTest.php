<?php

use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as S;

/*
| Akses negatif ATT (template NegativeAccess):
|  ROLE : tanpa ATT.view ditolak (403); pelihat tidak meninjau, mengoreksi, mengimpor, mengekspor, atau mengubah kebijakan; karyawan tidak membuka Management;
|  SCOPE: catatan, koreksi, foto, bukti, dan site di luar scope = 404; daftar tidak menyebut nama;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tautan berkas tanpa tanda tangan ditolak; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow(F::NOW);
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = AssignmentFixtures::slot();
    $worker = F::worker();
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    F::shift($worker);
    F::requireSelfie($worker['placement']->site_id);
    $record = F::clock($worker, 'in', ['photo' => F::selfie()]);
    Carbon::setTestNow('2026-11-02 09:00:00');
    $record = F::clock($worker, 'out', ['photo' => F::selfie()]);
    $correction = app(SubmitAttendanceCorrection::class)->handle($worker['user'], ['work_date' => S::day(), 'clock_in' => '08:00', 'reason' => 'x', 'evidence' => F::selfie()], 'seed');
    $event = $record->events()->first();
    $site = $worker['placement']->site_id;

    $nobody = O::user([]);
    $viewer = F::viewer();
    $employee = F::portalUser();
    $everything = [['ATT.view', 'ATT.review', 'ATT.correct', 'ATT.configure', 'ATT.import', 'ATT.export'], [['site', $mine['site']->id]]];
    $scoped = O::user(...$everything);

    $unchanged = fn () => expect(AttendanceRecord::count())->toBe(1)->and($record->fresh()->state)->toBe('complete')->and(AttendanceCorrection::count())->toBe(1)->and(AttendancePolicy::count())->toBe(1);
    [$r, $c, $e] = [$record->id, $correction->id, $event->id];
    $photo = URL::temporarySignedRoute('att.photo', now()->addMinutes(5), ['event' => $e]);
    $evidence = URL::temporarySignedRoute('att.corrections.evidence', now()->addMinutes(5), ['correction' => $c]);

    $reviewForm = ['records' => [$r => RecordVersion::of($record)], 'decision' => 'validate', 'key' => 'n1'];
    $correctionForm = ['employee_id' => $worker['employee']->id, 'work_date' => S::day(), 'clock_in' => '08:00', 'reason' => 'x', 'key' => 'n2'];
    $policyForm = ['site_id' => $site, 'selfie_required' => 0, 'effective_from' => S::day(), 'reason' => 'x', 'version' => str_repeat('a', 64), 'key' => 'n3'];

    $cases = [];
    foreach (['/attendance', "/attendance/records/{$r}", '/attendance/recap', '/attendance/export', '/attendance/corrections', '/attendance/corrections/create', "/attendance/corrections/{$c}", '/attendance/import', '/attendance/policies', $photo, $evidence] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach ([['/attendance/review', $reviewForm], ['/attendance/corrections', $correctionForm], ['/attendance/policies', $policyForm], ['/attendance/import', ['token' => 'x', 'key' => 'n4']]] as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $data, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/attendance/export', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/attendance', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/employee/attendance/clock', fn () => $viewer, 403, ['type' => 'in', 'key' => 'n5'] + F::INSIDE, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/employee/attendance/clock', null, 302, ['type' => 'in', 'key' => 'n6'] + F::INSIDE, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/attendance/photos/{$e}", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/attendance/corrections/{$c}/evidence", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/attendance/records/{$r}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/attendance/review', fn () => $scoped, 404, $reviewForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/attendance/corrections/{$c}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $photo, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $evidence, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/attendance/corrections', fn () => $scoped, 404, $correctionForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/attendance/policies', fn () => $scoped, 404, $policyForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/attendance/records/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $range = 'from='.S::day().'&to='.S::day();
    foreach (["/attendance?{$range}", "/attendance/recap?{$range}", '/attendance/corrections', '/attendance/corrections/create?date='.S::day().'&number='.$worker['employee']->employee_number, '/attendance/policies'] as $url) {
        $this->actingAs($scoped)->get($url)->assertOk()->assertDontSee('Nama Rahasia');
    }

    expect($this->actingAs($scoped)->get("/attendance/export?{$range}")->assertOk()->streamedContent())->not->toContain('Nama Rahasia');
});

it('has no DELETE route for attendance', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'attendance') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
