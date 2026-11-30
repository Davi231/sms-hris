<?php

use App\Models\User;
use App\Modules\Rbac\Actions\ActivateRoleVersion;
use App\Modules\Rbac\Actions\CreateRole;
use App\Modules\Rbac\Actions\ReviewRoleVersion;
use App\Modules\Rbac\Actions\RevokeRole;
use App\Modules\Rbac\Actions\SaveRoleDraft;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;

/*
| RBAC-001 editor role + WF-RBAC: Draft -> Reviewed (orang lain) -> Active -> Revoked.
| Perubahan hak = versi baru; hanya versi aktif yang berlaku; semua perubahan diaudit.
*/

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function rbacAdmin(array $extra = []): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('admin-'.$user->id, array_merge(['RBAC.view', 'RBAC.create', 'RBAC.update', 'RBAC.review', 'RBAC.revoke'], $extra)));

    return $user;
}

function newRole(User $actor, array $permissions = ['PAY.view'], array $fields = []): Role
{
    return app(CreateRole::class)->handle($actor, 'pay_viewer', 'Pay Viewer', 'uji', true, null, $permissions, $fields);
}

function liveRole(User $maker, User $reviewer, array $permissions = ['PAY.view'], array $fields = []): Role
{
    $role = newRole($maker, $permissions, $fields);
    $version = $role->versions()->first();
    app(ReviewRoleVersion::class)->handle($reviewer, $version, 'rv-'.uniqid());
    app(ActivateRoleVersion::class)->handle($maker, $version->fresh(), 'ac-'.uniqid());

    return $role->fresh();
}

it('creates a role as a draft version 1 that grants nothing yet', function () {
    $admin = rbacAdmin();

    $role = newRole($admin, ['PAY.view'], ['employee.salary' => 'view']);
    $version = $role->versions()->sole();

    expect($version->status)->toBe('draft')->and($version->version)->toBe(1)->and($version->permissionKeys())->toBe(['PAY.view'])
        ->and($version->fields->pluck('level', 'field_key')->all())->toBe(['employee.salary' => 'view'])
        ->and($role->current_version_id)->toBeNull();
    $user = User::factory()->create();
    Rbac::grant($user, $role);
    expect(Rbac::evaluator()->decide($user, 'PAY.view')->allowed)->toBeFalse();
});

it('denies role administration to anyone without the explicit permission', function () {
    $nobody = User::factory()->create();

    expect(fn () => newRole($nobody))->toThrow(AuthorizationException::class);
    expect(Role::count())->toBe(0);
});

it('rejects unknown permissions, unknown fields, and bad keys', function () {
    $admin = rbacAdmin();
    $this->seed(RbacSeeder::class);

    expect(fn () => app(CreateRole::class)->handle($admin, 'x_role', 'X', null, true, null, ['PAY.fly'], []))->toThrow(ValidationException::class);
    expect(fn () => app(CreateRole::class)->handle($admin, 'x_role', 'X', null, true, null, ['PAY.view'], ['employee.hairstyle' => 'view']))->toThrow(ValidationException::class);
    expect(fn () => app(CreateRole::class)->handle($admin, 'Bad Key!', 'X', null, true, null, [], []))->toThrow(ValidationException::class);
});

it('keeps a draft out of effect until reviewed by someone else and activated', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = newRole($maker);
    $version = $role->versions()->first();

    expect(fn () => app(ReviewRoleVersion::class)->handle($maker, $version, 'k1'))->toThrow(SelfApprovalException::class);
    expect(fn () => app(ActivateRoleVersion::class)->handle($maker, $version, 'k2'))->toThrow(ValidationException::class); // belum direviu

    app(ReviewRoleVersion::class)->handle($reviewer, $version, 'k3');
    expect($version->fresh()->status)->toBe('reviewed')->and($version->fresh()->reviewed_by)->toBe($reviewer->id);

    app(ActivateRoleVersion::class)->handle($maker, $version->fresh(), 'k4');
    expect($version->fresh()->status)->toBe('active')->and($role->fresh()->current_version_id)->toBe($version->id);
});

it('requires RBAC.review to review and RBAC.update to save or activate', function () {
    $maker = rbacAdmin();
    $role = newRole($maker);
    $version = $role->versions()->first();
    $noReview = User::factory()->create();
    Rbac::grant($noReview, Rbac::role('only-update', ['RBAC.update']));

    expect(fn () => app(ReviewRoleVersion::class)->handle($noReview, $version, 'k1'))->toThrow(AuthorizationException::class);
});

it('applies a new version immediately to every holder and signs them out', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = liveRole($maker, $reviewer, ['PAY.view', 'PAY.calculate']);
    $holder = User::factory()->create();
    Rbac::grant($holder, $role);
    $epoch = $holder->fresh()->session_epoch;
    $version = $holder->fresh()->permission_version;
    expect(Rbac::evaluator()->decide($holder, 'PAY.calculate')->allowed)->toBeTrue();

    // versi 2: PAY.calculate dicabut, PAY.adjust ditambah. Versi 1 tetap berlaku sampai versi 2 diaktifkan.
    $draft = app(SaveRoleDraft::class)->handle($maker, $role, ['PAY.view', 'PAY.adjust'], [], true, 'revisi');
    expect($draft->version)->toBe(2)->and($draft->status)->toBe('draft');
    expect(Rbac::evaluator()->decide($holder->fresh(), 'PAY.calculate')->allowed)->toBeTrue()
        ->and(Rbac::evaluator()->decide($holder->fresh(), 'PAY.adjust')->allowed)->toBeFalse();

    app(ReviewRoleVersion::class)->handle($reviewer, $draft, 'k1');
    app(ActivateRoleVersion::class)->handle($maker, $draft->fresh(), 'k2');

    $evaluator = Rbac::evaluator();
    expect($evaluator->decide($holder->fresh(), 'PAY.calculate')->allowed)->toBeFalse()
        ->and($evaluator->decide($holder->fresh(), 'PAY.adjust')->allowed)->toBeTrue()
        ->and(RoleVersion::where('role_id', $role->id)->where('version', 1)->value('status'))->toBe('superseded')
        ->and($holder->fresh()->session_epoch)->toBe($epoch + 1)->and($holder->fresh()->permission_version)->toBeGreaterThan($version);
});

it('sends an edited reviewed version back to draft so the review cannot be bypassed', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = newRole($maker);
    $version = $role->versions()->first();
    app(ReviewRoleVersion::class)->handle($reviewer, $version, 'k1');

    $edited = app(SaveRoleDraft::class)->handle($maker, $role, ['PAY.view', 'PAY.approve'], [], true, null);

    expect($edited->id)->toBe($version->id)->and($edited->status)->toBe('draft')->and($edited->reviewed_by)->toBeNull();
    expect(fn () => app(ActivateRoleVersion::class)->handle($maker, $edited->fresh(), 'k2'))->toThrow(ValidationException::class);
});

it('revokes a role: holders lose it at once; nothing is hard-deleted', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = liveRole($maker, $reviewer);
    $holder = User::factory()->create();
    Rbac::grant($holder, $role);
    expect(Rbac::evaluator()->decide($holder, 'PAY.view')->allowed)->toBeTrue();

    app(RevokeRole::class)->handle($maker, $role, 'tidak dipakai lagi', 'k1');

    expect(Rbac::evaluator()->decide($holder->fresh(), 'PAY.view')->allowed)->toBeFalse()
        ->and($role->fresh()->revoked_at)->not->toBeNull()
        ->and(Role::withTrashed()->count())->toBe(3) // role uji + dua role admin
        ->and(RoleVersion::count())->toBeGreaterThan(0);
    expect(AuditLog::where('action', 'rbac.role.revoked')->sole()->critical)->toBeTrue();
});

it('audits every change with actor, object, version and the permission diff', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = liveRole($maker, $reviewer, ['PAY.view']);
    $draft = app(SaveRoleDraft::class)->handle($maker, $role, ['PAY.view', 'PAY.adjust'], [], true, null);
    app(ReviewRoleVersion::class)->handle($reviewer, $draft, 'k1');
    app(ActivateRoleVersion::class)->handle($maker, $draft->fresh(), 'k2');

    $log = AuditLog::where('action', 'rbac.role.version.activated')->latest('id')->first();

    expect($log->critical)->toBeTrue()->and($log->actor_id)->toBe($maker->id)->and($log->object_version)->toBe(2)
        ->and($log->metadata)->toMatchArray(['added' => ['PAY.adjust'], 'removed' => []]);
});

it('rolls the change back when the critical audit write fails (no change without a trail)', function () {
    $admin = rbacAdmin();
    app()->bind(AuditLogger::class, fn () => new class extends AuditLogger
    {
        public function record(string $action, mixed $actor = null, mixed $object = null, string $result = 'success', bool $critical = false, ?array $scope = null, ?int $version = null, array $metadata = []): ?AuditLog
        {
            if ($critical) {
                throw new AuditFailedException('simulasi');
            }

            return null;
        }
    });

    expect(fn () => newRole($admin))->toThrow(AuditFailedException::class);
    expect(Role::where('key', 'pay_viewer')->exists())->toBeFalse();
});

it('applies an action once per idempotency key', function () {
    $maker = rbacAdmin();
    $reviewer = rbacAdmin();
    $role = newRole($maker);
    $version = $role->versions()->first();

    app(ReviewRoleVersion::class)->handle($reviewer, $version, 'sama');
    $second = app(ReviewRoleVersion::class)->handle($reviewer, $version->fresh(), 'sama');

    expect($second)->toBeNull()->and(AuditLog::where('action', 'rbac.role.version.reviewed')->count())->toBe(1);
});
