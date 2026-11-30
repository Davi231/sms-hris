<?php

use Tests\Support\NegativeAccess;

require_once __DIR__.'/helpers.php';

/*
| Akses negatif modul AUTH (template NegativeAccess; dimensi ROLE, SCOPE, URL):
|  ROLE  : pengguna login tanpa hak portal ditolak.
|  SCOPE : portal lain (hak berlaku hanya untuk portalnya sendiri) ditolak.
|  URL   : URL langsung tanpa sesi diarahkan ke login; tidak ada kebocoran isi.
*/

it('refuses portal pages without the portal permission', function () {
    $employee = authTestUser(permissions: ['PORTAL.employee']);
    $applicant = authTestUser(permissions: ['PORTAL.career']);
    $nobody = authTestUser(permissions: []);

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/management', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/management', fn () => $employee, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/employee', fn () => $applicant, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/career/account', fn () => $employee, 403),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('sends guests to login for every protected URL and keeps secrets off the page', function () {
    foreach (['/management', '/employee', '/career/account', '/no-access', '/mfa/setup', '/mfa/challenge', '/profile'] as $url) {
        NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302));
    }

    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'POST', '/logout', null, 302));
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'POST', '/profile/password', null, 302));
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'POST', '/mfa/verify', null, 302));
});
