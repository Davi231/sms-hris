<?php

use App\Modules\Report\Models\ReportExport;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures;

/* Akses negatif RPT: ROLE tanpa izin 403; SCOPE ekspor milik orang lain 404; URL ekspor dan unduh langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    A::boot();
    Storage::fake('report');
    $nobody = OrgFixtures::user([]);
    $viewer = OrgFixtures::user(['RPT.view']);
    $other = OrgFixtures::user(['RPT.view', 'RPT.export']);
    $owner = OrgFixtures::user(['RPT.view', 'RPT.export']);
    $export = ReportExport::create(['user_id' => $owner->id, 'type' => 'workforce', 'filters' => ['date' => '2026-01-01'], 'scope_hash' => str_repeat('0', 64), 'status' => 'queued']);
    $unchanged = fn () => expect(ReportExport::count())->toBe(1);

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/reports', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/reports/exports', fn () => $viewer, 403, ['type' => 'workforce', 'key' => 'n1'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/reports/exports/{$export->id}/download", fn () => $other, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/reports?type=payroll', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/reports/exports/{$export->id}/download", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/reports/exports/{$export->id}/download", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
