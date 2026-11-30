<?php

use App\Modules\Offboarding\Models\OffboardingCase;
use Illuminate\Support\Carbon;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OffboardingFixtures as O;
use Tests\Support\OrgFixtures;

/* Akses negatif OFF: ROLE tanpa izin 403; SCOPE site lain 404; URL aksi langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    O::boot();
    $worker = A::worker();
    $case = O::submit(O::hr(), $worker['employee'], '2026-11-30');
    $nobody = OrgFixtures::user([])->fresh();
    $viewer = OrgFixtures::user(['OFF.view'])->fresh();
    $elsewhere = O::hr([['site', 999999]]);
    $unchanged = fn () => expect(OffboardingCase::query()->sole()->getAttribute('status'))->toBe('in_review');

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/offboarding', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/offboarding/{$case->id}/decide", fn () => $viewer, 403, ['decision' => 'approve', 'key' => 'n1'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/offboarding/{$case->id}/cancel", fn () => $viewer, 403, ['note' => 'x', 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/offboarding/{$case->id}", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/offboarding', fn () => $worker['user']->fresh(), 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/offboarding/{$case->id}", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    Carbon::setTestNow();
});
