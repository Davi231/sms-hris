<?php

use App\Modules\Assignment\Models\Assignment;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/*
| Akses negatif ASN (template NegativeAccess):
|  ROLE : tanpa ASN.view/manage ditolak (403);
|  SCOPE: penempatan di luar scope = 404 (detail, mutasi, tanggal selesai, batal); tujuan di luar scope = 404; scope unit tidak dapat mengelola;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = F::slot();
    $other = F::slot();
    $own = F::place(null, $mine);
    $employee = F::employee();
    $row = F::place($employee, $other, ['start_date' => F::day(5)]);
    $nobody = O::user([]);
    $viewer = F::viewer();
    $scoped = F::manager([['project', $mine['project']->id]]);
    $unit = F::manager([['unit', $employee->currentEmployment()->unit_id]]);
    $unchanged = fn () => expect(Assignment::count())->toBe(2)->and($row->fresh()->cancelled_at)->toBeNull()->and($row->fresh()->end_date->toDateString())->toBe(F::day(90))
        ->and($own->fresh()->end_date->toDateString())->toBe(F::day(90));

    $form = fn (array $slot, array $extra = []) => $extra + ['slot' => $slot['project']->id.':'.$slot['site']->id, 'position_id' => $slot['position'], 'location_mode' => 'site',
        'start_date' => F::day(20), 'end_date' => F::day(40), 'reason' => 'percobaan', 'key' => 'n-'.uniqid()];
    $new = $form($other, ['employee_number' => $employee->employee_number]);
    $into = $form($other);
    $end = ['end_date' => F::day(30), 'reason' => 'percobaan', 'key' => 'n-end'];
    $reason = ['reason' => 'percobaan', 'key' => 'n-cancel'];
    $id = $row->id;

    $cases = [
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/placements', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/placements/{$id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/placements/create', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/placements/{$id}/mutate", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/placements', fn () => $viewer, 403, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/placements/check', fn () => $viewer, 403, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/placements/{$id}/mutate", fn () => $viewer, 403, $into, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/placements/{$id}/mutate/check", fn () => $viewer, 403, $into, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/placements/{$id}/end", fn () => $viewer, 403, $end, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/placements/{$id}/cancel", fn () => $viewer, 403, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/placements/{$id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/placements/{$id}/mutate", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/placements', fn () => $scoped, 404, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/placements/check', fn () => $scoped, 404, $new, $unchanged),
        // Menarik karyawan dari proyek lain, atau mengirimnya ke proyek lain.
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$id}/mutate", fn () => $scoped, 404, $form($mine), $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$own->id}/mutate", fn () => $scoped, 404, $into, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$own->id}/mutate/check", fn () => $scoped, 404, $into, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$id}/end", fn () => $scoped, 404, $end, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$id}/cancel", fn () => $scoped, 404, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/placements/{$id}", fn () => $unit, 200),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/placements/{$id}/cancel", fn () => $unit, 404, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/placements/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/placements', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/placements/{$id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/placements/create?number='.$employee->employee_number, null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/placements', null, 302, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/placements/{$id}/mutate", null, 302, $into, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/placements/{$id}/cancel", null, 302, $reason, $unchanged),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('has no DELETE route for placements', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'placements') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
