<?php

use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as S;

/*
| Akses negatif LEV (template NegativeAccess):
|  ROLE : tanpa LEV.view ditolak (403); pelihat tidak mencatat, mengubah saldo, jenis, atau membatalkan; karyawan tidak membuka Management;
|  SCOPE: permintaan, lampiran, saldo, dan karyawan di luar scope = 404; daftar tidak menyebut nama; karyawan lain tidak membuka milik orang;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; lampiran tanpa tanda tangan ditolak; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = AssignmentFixtures::slot();
    $worker = F::worker();
    $worker['employee']->update(['full_name' => 'Nama Rahasia']);
    $intruder = F::worker();
    $type = F::type();
    $sick = F::type(['uses_balance' => false, 'requires_attachment' => true]);
    $balance = F::balance($worker, $type, 10);
    $pending = F::request($worker, $type, 1, 2);
    $attached = F::request($worker, $sick, 5, 5, ['attachment' => A::selfie()]);
    $returned = F::request($worker, $type, 8, 8);
    F::decide($returned, 'return');

    $nobody = O::user([]);
    $viewer = F::viewer();
    $employee = $intruder['user'];
    $scoped = O::user(['LEV.view', 'LEV.create', 'LEV.update', 'LEV.review'], [['site', $mine['site']->id]]);
    $unchanged = fn () => expect(LeaveRequest::count())->toBe(3)->and($pending->fresh()->status())->toBe('in_review')->and($returned->fresh()->status())->toBe('returned')
        ->and(LeaveBalance::count())->toBe(1)->and(F::summary($balance)['entitled'])->toBe(10)->and(LeaveType::count())->toBe(2)->and($type->fresh()->status)->toBe('active');

    [$p, $a, $r, $b, $t] = [$pending->id, $attached->id, $returned->id, $balance->id, $type->id];
    $attachment = URL::temporarySignedRoute('lev.attachment', now()->addMinutes(5), ['leave' => $a]);
    $why = ['reason' => 'percobaan', 'key' => 'n1'];
    $requestForm = ['employee_id' => $worker['employee']->id, 'leave_type_id' => $t, 'start_date' => S::day(20), 'end_date' => S::day(20), 'reason' => 'x', 'key' => 'n2'];
    $grant = ['employee_numbers' => $worker['employee']->employee_number, 'leave_type_id' => $t, 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'days' => 3, 'reason' => 'x', 'key' => 'n3'];
    $adjust = ['days' => 5, 'reason' => 'x', 'version' => str_repeat('a', 64), 'key' => 'n4'];
    $typeForm = ['code' => 'NEG', 'name' => 'X', 'uses_balance' => 1, 'requires_attachment' => 0, 'is_paid' => 1, 'key' => 'n5'];

    $cases = [];
    foreach (['/leave', "/leave/requests/{$p}", '/leave/create', '/leave/calendar', '/leave/balances', '/leave/types', '/leave/recap', $attachment] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach ([['/leave/requests', $requestForm], ['/leave/balances', $grant], ["/leave/balances/{$b}/adjust", $adjust], ['/leave/types', $typeForm], ["/leave/types/{$t}", $typeForm + ['version' => str_repeat('a', 64)]],
        ["/leave/types/{$t}/deactivate", $why], ["/leave/requests/{$p}/cancel", $why]] as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $nobody, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $data, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/leave/requests', fn () => $viewer, 403, $requestForm, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/leave/balances', fn () => $viewer, 403, $grant, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/leave/types', fn () => $viewer, 403, $typeForm, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/leave/requests/{$a}/attachment", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/employee/leave', null, 302, $requestForm, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/leave', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/leave/requests/{$p}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $attachment, fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/leave/requests', fn () => $scoped, 404, $requestForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/leave/balances', fn () => $scoped, 302, $grant, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/leave/balances/{$b}/adjust", fn () => $scoped, 404, $adjust, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/leave/types', fn () => $scoped, 404, $typeForm, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/leave/requests/{$p}/cancel", fn () => $scoped, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/leave/requests/{$r}/edit", fn () => $employee, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/leave/requests/{$r}", fn () => $employee, 404, $requestForm + ['version' => str_repeat('a', 64)], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/employee/leave/requests/{$p}/cancel", fn () => $employee, 404, $why, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/leave/requests/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    foreach (['/leave', '/leave/calendar?month=2026-11', '/leave/balances', '/leave/recap?from=2026-11-01&to=2026-11-30', '/leave/create?number='.$worker['employee']->employee_number] as $url) {
        $this->actingAs($scoped)->get($url)->assertOk()->assertDontSee('Nama Rahasia');
    }
});

it('has no DELETE route for leave', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'leave') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
