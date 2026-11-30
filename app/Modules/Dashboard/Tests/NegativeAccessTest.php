<?php

use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures;

/* Akses negatif DASH: ROLE tanpa izin 403; SCOPE filter di luar scope tidak membocorkan baris (lihat DashboardTest); URL ekspor langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    A::boot();
    A::worker();
    $plain = OrgFixtures::user([], [['company']]);
    $viewer = OrgFixtures::user(['DASH.view'], [['company']]);
    $driller = OrgFixtures::user(['DASH.view', 'DASH.drill_down'], [['company']]);
    $worker = A::portalUser();

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/dashboard/employees', fn () => $plain, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/dashboard/employees', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/dashboard/unknown', fn () => $driller, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/dashboard/employees/export', fn () => $driller, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/dashboard/employees', fn () => $worker, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/dashboard/employees/export', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
