<?php

use App\Modules\Asset\Models\Asset;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures;

/* Akses negatif AST: ROLE tanpa izin 403; SCOPE site lain 404; URL tanpa sesi atau dari portal karyawan ditolak. */

it('refuses on role, scope and direct URL', function () {
    A::boot();
    $a = A::worker();
    $b = AssignmentFixtures::slot();
    $asset = Asset::create(['code' => 'X-1', 'name' => 'Alat', 'type' => 'Alat', 'kind' => 'unit', 'site_id' => $a['placement']->site_id, 'created_by' => 1]);
    $nobody = OrgFixtures::user([]);
    $viewer = OrgFixtures::user(['AST.view']);
    $elsewhere = OrgFixtures::user(['AST.view', 'AST.manage'], [['site', 999999]]);
    $unchanged = fn () => expect(Asset::query()->sole()->status)->toBe('available');
    $payload = ['employee_number' => $a['employee']->employee_number, 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/assets', fn () => $nobody->fresh(), 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/assets/{$asset->id}/handover", fn () => $viewer->fresh(), 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/assets/{$asset->id}", fn () => $elsewhere->fresh(), 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/assets/{$asset->id}/handover", fn () => $elsewhere->fresh(), 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/assets/recap', fn () => $a['user']->fresh(), 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/assets/{$asset->id}/handovers/1/incident", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
