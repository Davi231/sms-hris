<?php

use Illuminate\Support\Carbon;
use Tests\Support\AttendanceFixtures;
use Tests\Support\EmployeeFixtures;
use Tests\Support\HiringFixtures as H;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/* Akses negatif CTR: ROLE tanpa izin 403; SCOPE unit lain dan milik karyawan lain 404; URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $contract = H::approved(EmployeeFixtures::active());
    H::step($contract, 'send');
    $id = $contract->id;
    $nobody = O::user([]);
    $scoped = O::user(['CTR.view', 'CTR.download'], [['unit', 999999]]);
    $other = AttendanceFixtures::worker();
    Rbac::grant($other['user'], Rbac::role('ctr-other', ['CTR.view', 'CTR.download']), [['own']]);
    $unchanged = fn () => expect($contract->fresh()->getAttribute('status'))->toBe('sent');

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/contracts/{$id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/contracts/{$id}/cancel", fn () => $nobody, 403, ['key' => 'n1', 'reason' => 'x'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/contracts/{$id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/contracts/{$id}/download/pdf", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/contracts/{$id}", fn () => $other['user'], 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/contracts/{$id}/download/pdf", fn () => $other['user'], 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/contracts/{$id}/download/pdf", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/employee/contracts/{$id}", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    Carbon::setTestNow();
});
