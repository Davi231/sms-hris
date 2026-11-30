<?php

use App\Models\User;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use Tests\Support\Rbac;

/*
| Seed role dari PRD bagian L. TODO-DEC-08: role aktual belum disahkan, jadi semua
| role berstatus DRAFT (tidak berlaku) sampai direviu dan diaktifkan.
*/

beforeEach(fn () => $this->seed(RbacSeeder::class));

it('seeds every role of PRD section L as a draft version 1', function () {
    expect(Role::count())->toBe(23)
        ->and(RoleVersion::where('status', 'draft')->where('version', 1)->count())->toBe(23)
        ->and(RoleVersion::where('status', '!=', 'draft')->count())->toBe(0)
        ->and(Role::whereNotNull('current_version_id')->count())->toBe(0);
});

it('gives no effective permission before a role version is activated', function () {
    $user = User::factory()->create();
    $role = Role::where('key', 'payroll_staff')->sole();
    Rbac::grant($user, $role);

    expect(Rbac::evaluator()->decide($user, 'PAY.view')->allowed)->toBeFalse();
});

it('is idempotent and does not overwrite a role a human has touched', function () {
    $role = Role::where('key', 'tax_staff')->sole();
    $role->versions()->first()->update(['last_edited_by' => User::factory()->create()->id]);
    $role->versions()->first()->permissions()->where('permission_key', 'TAX.export')->delete();

    $this->seed(RbacSeeder::class);

    expect(Role::count())->toBe(23)->and(RoleVersion::count())->toBe(23)
        ->and($role->versions()->first()->permissionKeys())->not->toContain('TAX.export');
});

it('follows the PRD L matrix on the separation of duties', function () {
    $keys = fn (string $role) => RoleVersion::where('role_id', Role::where('key', $role)->value('id'))->first()->permissionKeys();

    expect($keys('payroll_staff'))->toContain('PAY.calculate', 'PAY.submit')->not->toContain('PAY.approve', 'PAY.publish', 'PAY.payment')
        ->and($keys('payroll_manager'))->toContain('PAY.approve', 'PAY.publish')->not->toContain('PAY.calculate', 'PAY.payment')
        ->and($keys('tax_staff'))->toContain('TAX.calculate')->not->toContain('PAY.approve', 'PAY.publish')
        ->and($keys('finance'))->toContain('PAY.payment', 'PAY.reconcile')->not->toContain('PAY.adjust', 'PAY.approve')
        ->and($keys('super_admin'))->toContain('RBAC.assign', 'CFG.configure', 'AUD.review')->not->toContain('PAY.view', 'TAX.view', 'HLP.view')
        ->and($keys('auditor'))->not->toContain('PAY.view')
        ->and($keys('employee'))->toContain('PAY.view', 'PAY.download')->not->toContain('PAY.approve', 'PAY.adjust', 'KPI.review')
        ->and($keys('applicant'))->not->toContain('ATS.view', 'EMP.view')
        ->and($keys('client_pic'))->not->toContain('PAY.view', 'TAX.view', 'HLP.view');
});

it('gives Super Admin view-only access to the business modules, without any field grant', function () {
    $version = RoleVersion::where('role_id', Role::where('key', 'super_admin')->value('id'))->sole();
    $keys = collect($version->permissionKeys());

    foreach (['EMP', 'ORG', 'CLI', 'PRO', 'SITE', 'ASN', 'MAN', 'SHF', 'ATT', 'LEV', 'OVT', 'FRM', 'WRK', 'KPI', 'PER', 'ATS', 'ASM', 'CTR', 'ONB', 'BEN', 'DOC', 'DASH', 'RPT', 'REI', 'AST', 'OFF', 'TRN', 'CPT', 'BIL'] as $module) {
        expect($keys->filter(fn (string $key) => str_starts_with($key, $module.'.'))->values()->all())->toBe([$module.'.view']);
    }

    expect($version->fields()->count())->toBe(0);
});

it('keeps MFA required for every role except Employee, Applicant and Client PIC', function () {
    expect(Role::where('requires_mfa', false)->pluck('key')->sort()->values()->all())->toBe(['applicant', 'client_pic', 'employee'])
        ->and(Role::where('requires_mfa', true)->count())->toBe(20);
});

it('flags critical permissions and keeps routine ones non-critical', function () {
    expect(Permission::where('key', 'PAY.approve')->value('is_critical'))->toBeTrue()
        ->and(Permission::where('key', 'RBAC.assign')->value('is_critical'))->toBeTrue()
        ->and(Permission::where('key', 'TAX.export')->value('is_critical'))->toBeTrue()
        ->and(Permission::where('key', 'PAY.view')->value('is_critical'))->toBeFalse()
        ->and(Permission::where('key', 'ESS.view')->value('is_critical'))->toBeFalse();
});

it('scopes the sensitive fields: Tax gets no bank account, HR gets no salary by default', function () {
    $fields = fn (string $role) => RoleVersion::where('role_id', Role::where('key', $role)->value('id'))->first()->fields->pluck('level', 'field_key')->all();

    expect($fields('tax_staff'))->not->toHaveKey('employee.bank_account')
        ->and($fields('hr_general'))->toBe([])
        ->and($fields('payroll_staff'))->toHaveKey('employee.salary');
    expect(array_keys(RoleMatrix::FIELDS))->toContain('employee.salary', 'employee.bank_account', 'employee.nik', 'ticket.confidential');
});

it('re-syncs an untouched seed draft with the matrix (e.g. after the AUTH permissions changed)', function () {
    $role = Role::where('key', 'super_admin')->sole();
    $role->versions()->first()->permissions()->delete();
    $role->versions()->first()->permissions()->create(['permission_key' => 'AUTH.invite']);

    $this->seed(RbacSeeder::class);

    $keys = $role->versions()->first()->fresh()->permissionKeys();
    expect($keys)->toContain('AUTH.create', 'AUTH.deactivate', 'AUTH.activate', 'AUTH.reset_password', 'RBAC.assign')->not->toContain('AUTH.invite');
});

it('drops obsolete permissions that no role version references', function () {
    Permission::create(['key' => 'AUTH.suspend', 'module' => 'AUTH', 'action' => 'suspend', 'is_critical' => true]);

    $this->seed(RbacSeeder::class);

    expect(Permission::where('key', 'AUTH.suspend')->exists())->toBeFalse()->and(Permission::where('key', 'AUTH.deactivate')->exists())->toBeTrue();
});
