<?php

use App\Models\User;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/* Akses negatif Panduan: ROLE portal salah 403; SCOPE topik menu yang tidak boleh dibuka 404; URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    $user = function (string $key, array $permissions): User {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('guide-neg-'.$key, $permissions), [['own']]);

        return $user->fresh();
    };
    $employee = $user('emp', ['PORTAL.employee']);
    $manager = $user('mgmt', ['PORTAL.management']);
    $nobody = User::factory()->create();

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/guide', fn () => $employee, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/guide', fn () => $manager, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/client/guide', fn () => $nobody->fresh(), 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/guide/payroll', fn () => $manager, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/employee/guide/payslip', fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/guide/audit', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/employee/guide/attendance', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
