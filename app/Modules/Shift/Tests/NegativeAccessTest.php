<?php

use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftPattern;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as F;

/*
| Akses negatif SHF (template NegativeAccess):
|  ROLE : tanpa SHF.view ditolak (403); peninjau tidak mengubah; penyusun tidak menerbitkan; portal employee tidak membuka halaman Management;
|  SCOPE: jadwal, template, dan koreksi di luar scope = 404; filter tidak membocorkan nama;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    [$mine, $other] = [AssignmentFixtures::slot(), AssignmentFixtures::slot()];
    $theirs = F::placed($other, AssignmentFixtures::employee(['full_name' => 'Nama Rahasia']));
    $template = F::template(['site_id' => $other['site']->id]);
    $draft = F::draft($theirs, 5, $template);
    $pattern = app(SaveShiftPattern::class)->handle(F::admin(), null, ['code' => 'ROT9', 'name' => 'Pola', 'site_id' => $other['site']->id, 'days' => [$template->id]], 'seed-p');
    $holiday = app(SaveCalendarException::class)->handle(F::admin(), null, ['site_id' => $other['site']->id, 'date' => F::day(9), 'name' => 'Libur'], 'seed-h');
    Carbon::setTestNow('2026-11-04 03:00:00');
    $past = F::draft($theirs, -1, $template, ['kind' => 'off']);
    $correction = app(SubmitShiftCorrection::class)->handle(F::admin(), ['from' => F::day(-1), 'to' => F::day(-1)], 'Koreksi', 'seed-c');

    $nobody = O::user([]);
    $viewer = O::user(['SHF.view']);
    $editor = O::user(['SHF.view', 'SHF.edit']);
    $employee = F::portalUser();
    $scoped = O::user(['SHF.view', 'SHF.configure', 'SHF.correct', 'SHF.import', 'SHF.publish'], [['site', $mine['site']->id]]);

    $unchanged = fn () => expect(ShiftEntry::count())->toBe(2)->and($draft->fresh()->state)->toBe('draft')->and($past->fresh()->state)->toBe('in_review')
        ->and(ShiftTemplate::count())->toBe(1)->and($template->fresh()->status)->toBe('active')->and($pattern->fresh()->status)->toBe('active')
        ->and($holiday->fresh()->status)->toBe('active')->and(ShiftCorrection::count())->toBe(1)->and(ShiftPattern::count())->toBe(1)->and(ShiftCalendarException::count())->toBe(1);

    $why = ['reason' => 'percobaan', 'key' => 'n1'];
    $cell = '/schedules/entry?employee='.$theirs->employee_id.'&date='.F::day(-1);
    $entry = ['employee_id' => $theirs->employee_id, 'assignment_id' => $theirs->id, 'work_date' => F::day(3), 'kind' => 'off', 'version' => str_repeat('a', 64), 'key' => 'n2'];
    $range = ['from' => F::day(), 'to' => F::day(5), 'key' => 'n3'];
    $bulk = ['from' => F::day(), 'to' => F::day(5), 'mode' => 'off', 'site_id' => $other['site']->id, 'key' => 'n4'];
    $newTemplate = F::templateData(['code' => 'NEG1', 'site_id' => $other['site']->id, 'key' => 'n5']);
    [$d, $t, $p, $h, $c] = [$draft->id, $template->id, $pattern->id, $holiday->id, $correction->id];

    $cases = [];
    foreach (['/schedules', $cell, '/schedules/publish', '/schedules/bulk', '/schedules/templates', '/schedules/patterns', '/schedules/import', "/schedules/corrections/{$c}"] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    $writes = [
        ['/schedules/entry', $entry], ["/schedules/entry/{$d}/discard", $why + ['version' => str_repeat('a', 64)]], ['/schedules/publish', $range], ['/schedules/corrections', $range + ['reason' => 'x']],
        ['/schedules/bulk', $bulk], ['/schedules/templates', $newTemplate], ["/schedules/templates/{$t}", ['name' => 'X', 'version' => str_repeat('a', 64), 'key' => 'n6']], ["/schedules/templates/{$t}/deactivate", $why],
        ['/schedules/patterns', ['code' => 'NEG2', 'name' => 'X', 'site_id' => $other['site']->id, 'days' => 'OFF', 'key' => 'n7']], ["/schedules/patterns/{$p}/deactivate", $why],
        ['/schedules/exceptions', ['site_id' => $other['site']->id, 'date' => F::day(10), 'name' => 'X', 'key' => 'n8']], ["/schedules/exceptions/{$h}/deactivate", $why],
        ['/schedules/import', ['token' => 'x', 'key' => 'n9']],
    ];

    foreach ($writes as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $data, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/schedules/publish', fn () => $editor, 403, $range, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/schedules/templates', fn () => $editor, 403, $newTemplate, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/schedules/import', fn () => $editor, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $cell, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/schedules/entry', fn () => $scoped, 404, $entry, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/schedules/entry/{$d}/discard", fn () => $scoped, 404, $why + ['version' => str_repeat('a', 64)], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/schedules/templates', fn () => $scoped, 404, $newTemplate, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/schedules/templates/{$t}", fn () => $scoped, 404, ['name' => 'X', 'version' => str_repeat('a', 64), 'key' => 's1'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/schedules/templates/{$t}/deactivate", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/schedules/patterns/{$p}/deactivate", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/schedules/exceptions/{$h}/deactivate", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/schedules/corrections/{$c}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/schedules/corrections/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    // Daftar, preview publikasi, dan preview massal di luar scope tidak menyebut karyawan atau templatenya.
    foreach (['/schedules', '/schedules/publish?from='.F::day(-3).'&to='.F::day(5), '/schedules/bulk?preview=1&mode=off&from='.F::day().'&to='.F::day(2).'&site_id='.$other['site']->id, '/schedules/templates', '/schedules/patterns'] as $url) {
        $this->actingAs($scoped)->get($url)->assertOk()->assertDontSee('Nama Rahasia')->assertDontSee($template->code);
    }
});

it('has no DELETE route for schedules', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'schedules') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
