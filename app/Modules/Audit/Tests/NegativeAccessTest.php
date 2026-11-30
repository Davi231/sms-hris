<?php

use App\Models\User;
use App\Modules\Audit\AuditDomains;
use App\Modules\Audit\Models\AuditDomain;
use App\Support\Audit\AuditLog;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/*
| Akses negatif AUD (template NegativeAccess):
|  ROLE : tanpa permission AUD ditolak (halaman, detail, ekspor, review);
|  SCOPE: entri di luar domain audit pada scope tidak ada (404);
|  URL  : URL langsung tanpa sesi diarahkan ke login.
*/

it('refuses on role, scope and direct URL', function () {
    app(AuditDomains::class)->sync();
    $entry = AuditLog::create(['action' => 'approval.approved', 'occurred_at' => now(), 'result' => 'success', 'critical' => false]);
    $nobody = User::factory()->create();
    $rbacOnly = User::factory()->create();
    Rbac::grant($rbacOnly, Rbac::role('rbac-auditor', ['AUD.view']), [['resource', 'audit_domain', AuditDomain::where('key', 'rbac')->value('id')]]);

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/audit', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/audit/export', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/audit/review', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/audit/{$entry->id}", fn () => $rbacOnly, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/audit/{$entry->id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/audit/export', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
