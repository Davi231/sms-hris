<?php

use App\Modules\Manpower\Actions\LinkFill;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/*
| Akses negatif MAN (template NegativeAccess):
|  ROLE : tanpa MAN.view/manage/submit ditolak (403); pengaju tidak dapat menutup; penyetuju bukan pembuat;
|  SCOPE: permintaan di luar scope = 404 (detail, ubah, ajukan, batal, tutup, tautan, penggantian); tautan milik permintaan lain = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = F::slot(10);
    $other = F::slot(10);
    $own = F::approved($mine, ['target_date' => AssignmentFixtures::day()]);
    $theirs = F::approved($other, ['target_date' => AssignmentFixtures::day()]);
    $draft = F::draft($other);
    $placed = F::fill($other, 1)[0];
    $link = app(LinkFill::class)->handle(F::manager(), $theirs, $placed->id, 'seed');
    $nobody = O::user([]);
    $viewer = F::viewer();
    $submitter = F::submitter();
    $scoped = F::reviewer([['project', $mine['project']->id]]);
    $unchanged = fn () => expect(ManpowerRequest::count())->toBe(3)->and($theirs->fresh()->getAttribute('status'))->toBe('approved')
        ->and($draft->fresh()->getAttribute('status'))->toBe('draft')->and($draft->fresh()->quantity)->toBe(2)->and(ManpowerFill::count())->toBe(1)->and($link->fresh()->unlinked_at)->toBeNull();

    $form = ['slot' => $other['project']->id.':'.$other['site']->id, 'position_id' => $other['position'], 'quantity' => 1, 'target_date' => AssignmentFixtures::day(5), 'reason' => 'percobaan', 'key' => 'n1'];
    $why = ['reason' => 'percobaan', 'key' => 'n2'];
    $linkForm = ['assignment_id' => $placed->id, 'key' => 'n3'];
    $replace = ['assignment_id' => $placed->id, 'target_date' => AssignmentFixtures::day(200), 'reason' => 'percobaan', 'key' => 'n4'];
    $d = $draft->id;
    $t = $theirs->id;

    $cases = [
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/manpower', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/manpower/{$t}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/manpower/create', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/manpower', fn () => $viewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$d}", fn () => $viewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$d}/submit", fn () => $viewer, 403, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$d}/cancel", fn () => $viewer, 403, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$t}/close", fn () => $submitter, 403, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$t}/link", fn () => $viewer, 403, $linkForm, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$t}/fills/{$link->id}/unlink", fn () => $viewer, 403, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/manpower/{$t}/replacements", fn () => $viewer, 403, $replace, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/manpower/{$t}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/manpower', fn () => $scoped, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$d}", fn () => $scoped, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$d}/submit", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$d}/cancel", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$t}/close", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$t}/link", fn () => $scoped, 404, $linkForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$t}/replacements", fn () => $scoped, 404, $replace, $unchanged),
        // Tautan milik permintaan lain tidak dapat dijangkau lewat permintaan sendiri.
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/manpower/{$own->id}/fills/{$link->id}/unlink", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/manpower/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/manpower', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/manpower/{$t}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/manpower', null, 302, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/manpower/{$d}/submit", null, 302, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/manpower/{$t}/close", null, 302, $why, $unchanged),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('has no DELETE route for manpower requests', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'manpower') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
