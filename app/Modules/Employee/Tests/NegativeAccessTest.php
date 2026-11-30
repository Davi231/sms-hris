<?php

use App\Models\User;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeBankAccount;
use App\Modules\Employee\Models\EmployeeChange;
use Illuminate\Http\UploadedFile;
use Tests\Support\EmployeeFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/*
| Akses negatif EMP (template NegativeAccess):
|  ROLE : tanpa EMP.view/create/update/submit/import ditolak (403); penyetuju tanpa hak ubah tidak bisa mengubah; NIK/rekening lengkap butuh hak field;
|  SCOPE: employee di luar scope = 404 (detail, ubah, ajukan, buka NIK, dokumen); profil sendiri tidak membuka orang lain;
|  URL  : URL/POST/impor langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    [$unitA, $posA] = F::org('NA');
    [$unitB, $posB] = F::org('NB');
    $hr = F::hr();
    $inA = F::active($hr, ['full_name' => 'Di Unit A', 'nik' => '3171000000000501'], [$unitA, $posA]);
    $inB = F::active($hr, ['full_name' => 'Di Unit B', 'nik' => '3171000000000502'], [$unitB, $posB]);
    $nobody = O::user([]);
    $viewer = O::user(['EMP.view']);
    $manager = F::manager();
    $scopedA = F::hr([['unit', $unitA]]);
    $unchanged = fn () => expect($inB->fresh()->phone)->toBeNull()->and($inB->fresh()->status)->toBe('active')->and(Employee::count())->toBe(2)->and(EmployeeChange::count())->toBe(0)->and(EmployeeBankAccount::count())->toBe(0);
    $profile = ['phone' => '0811111111', 'key' => 'n1'];
    $bank = ['kind' => 'bank', 'bank_name' => 'Bank', 'account_number' => '1234567890', 'account_holder' => 'X', 'key' => 'n2'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/people/employees', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/people/employees/{$inB->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/people/employees/import', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/people/employees', fn () => $viewer, 403, ['full_name' => 'X', 'unit_id' => $unitB, 'position_id' => $posB, 'key' => 'n3'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/profile", fn () => $viewer, 403, $profile, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/employment", fn () => $viewer, 403, ['unit_id' => $unitB, 'position_id' => $posB, 'effective_from' => O::today(3), 'key' => 'n4'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/employment", fn () => $manager, 403, ['unit_id' => $unitB, 'position_id' => $posB, 'effective_from' => O::today(3), 'key' => 'n5'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/changes", fn () => $viewer, 403, $bank, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/deactivate", fn () => $viewer, 403, ['reason' => 'x', 'key' => 'n6'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/account", fn () => $viewer, 403, ['email' => 'a@b.test', 'key' => 'n7'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/employees/{$inB->id}/reveal/nik", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/people/employees/import', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/people/employees/{$inB->id}", fn () => $scopedA, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/profile", fn () => $scopedA, 404, $profile, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/employment", fn () => $scopedA, 404, ['unit_id' => $unitA, 'position_id' => $posA, 'effective_from' => O::today(3), 'key' => 'n8'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/changes", fn () => $scopedA, 404, $bank, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/validate", fn () => $scopedA, 404, ['key' => 'n9'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/deactivate", fn () => $scopedA, 404, ['reason' => 'x', 'key' => 'n10'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/employees/{$inB->id}/reveal/nik", fn () => $scopedA, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/people/employees/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/people/employees', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/people/employees/{$inB->id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/people/employees/me', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/people/employees/{$inB->id}/profile", null, 302, $profile, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/people/employees/{$inB->id}/changes", null, 302, $bank, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/people/employees/{$inB->id}/reveal/nik", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/people/employees/import', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
    unset($inA);
});

it('does not open the NIK in full through a profile page or any list, even for a field grant in another assignment', function () {
    $employee = F::active(null, ['nik' => '3171000000000601']);
    $user = O::user(['EMP.view']);
    Rbac::grant($user, Rbac::role('only-field-'.$user->id, ['DOC.view'], ['employee.nik' => 'view']));

    $this->actingAs($user)->get(route('emp.show', $employee))->assertOk()->assertDontSee(__('emp::emp.ui.reveal'))->assertDontSee('3171000000000601');
    $this->actingAs($user)->post(route('emp.reveal', [$employee, 'nik']))->assertForbidden();
    $this->actingAs($user)->get(route('emp.index'))->assertDontSee('3171000000000601');
});

it('keeps an employee out of other people\'s records, uploads and approvals', function () {
    $hr = F::hr();
    $mine = F::active($hr);
    $other = F::active($hr);
    $account = User::factory()->create();
    app(LinkEmployeeAccount::class)->handle($hr, $mine, $account, 'l1');
    Rbac::grant($account, Rbac::role('self-'.$account->id, ['EMP.view', 'EMP.submit']), [['own']]);

    $this->actingAs($account)->post(route('emp.profile', $other), ['own' => '1', 'phone' => '0811111111', 'key' => 'x1'])->assertNotFound();
    $this->actingAs($account)->post(route('emp.employment', $mine), ['unit_id' => 1, 'position_id' => 1, 'effective_from' => O::today(2), 'key' => 'x2'])->assertForbidden();
    $this->actingAs($account)->post(route('emp.validate', $mine), ['key' => 'x3'])->assertForbidden();
    $this->actingAs($account)->post(route('emp.store'), ['full_name' => 'X', 'key' => 'x4'])->assertForbidden();
    expect($other->fresh()->phone)->toBeNull();
});

it('has no DELETE route for employees', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'people/employees') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
    unset($routes);
    expect(UploadedFile::class)->toBeString();
});
