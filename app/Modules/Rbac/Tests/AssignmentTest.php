<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Rbac\Actions\ApproveAssignment;
use App\Modules\Rbac\Actions\AssignRole;
use App\Modules\Rbac\Actions\RejectAssignment;
use App\Modules\Rbac\Actions\RevokeAssignment;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;
use Tests\Support\ScopedThing;

/*
| RBAC-002 scope per penugasan; RBAC-004 pencabutan langsung efektif; aturan eskalasi:
| tidak self-assign, tidak melampaui scope pemberi, hak kritis butuh persetujuan orang kedua.
*/

function assigner(array $scopes = [['company']], array $permissions = ['RBAC.assign', 'RBAC.revoke', 'RBAC.approve']): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('assigner-'.$user->id, $permissions), $scopes);

    return $user;
}

function scopeOf(string $type, ?int $ref = null, ?string $resource = null): array
{
    return ['type' => $type, 'resource_type' => $resource, 'ref' => $ref];
}

function assign(User $actor, User $user, $role, array $scopes = [['type' => 'company', 'resource_type' => null, 'ref' => null]], ?string $from = null, ?string $to = null, ?string $key = null): ?RoleAssignment
{
    return app(AssignRole::class)->handle($actor, $user, $role, $scopes, $from ?? BusinessDate::today(), $to, 'penugasan uji', $key ?? 'k-'.uniqid());
}

beforeEach(function () {
    Permission::create(['key' => 'PAY.approve', 'module' => 'PAY', 'action' => 'approve', 'is_critical' => true]);
    Permission::create(['key' => 'PAY.view', 'module' => 'PAY', 'action' => 'view', 'is_critical' => false]);
});

it('assigns a routine role immediately with its own scope and effective date', function () {
    $actor = assigner();
    $user = User::factory()->create();
    $role = Rbac::role('viewer', ['PAY.view']);

    $assignment = assign($actor, $user, $role, [scopeOf('site', 9)], from: BusinessDate::today());

    expect($assignment->status)->toBe('active')->and($assignment->scopes)->toHaveCount(1)
        ->and(Rbac::evaluator()->decide($user->fresh(), 'PAY.view', new ScopedThing(['site' => 9]))->allowed)->toBeTrue()
        ->and(Rbac::evaluator()->decide($user->fresh(), 'PAY.view', new ScopedThing(['site' => 8]))->allowed)->toBeFalse();
    expect(AuditLog::where('action', 'rbac.assignment.created')->sole()->critical)->toBeTrue();
});

it('is default-deny for anyone without RBAC.assign', function () {
    $nobody = User::factory()->create();
    $role = Rbac::role('viewer', ['PAY.view']);

    expect(fn () => assign($nobody, User::factory()->create(), $role))->toThrow(AuthorizationException::class);
    expect(RoleAssignment::count())->toBe(0);
});

it('refuses to let anyone grant themselves a role (no self-escalation)', function () {
    $actor = assigner();
    $role = Rbac::role('viewer', ['PAY.view']);

    expect(fn () => assign($actor, $actor, $role))->toThrow(AuthorizationException::class);
    expect(RoleAssignment::where('user_id', $actor->id)->count())->toBe(1); // hanya penugasan role admin milik helper
    expect(AuditLog::where('action', 'rbac.grant.denied')->count())->toBe(1);
});

it('does not let a grantor exceed their own scope', function (array $actorScopes, array $requested, bool $allowed) {
    $actor = assigner($actorScopes);
    $role = Rbac::role('viewer', ['PAY.view']);
    $call = fn () => assign($actor, User::factory()->create(), $role, $requested);

    $allowed ? expect($call())->not->toBeNull() : expect($call)->toThrow(AuthorizationException::class);
})->with([
    'company covers any site' => [[['company']], [scopeOf('site', 9)], true],
    'site 1 covers site 1' => [[['site', 1]], [scopeOf('site', 1)], true],
    'site 1 cannot give site 2' => [[['site', 1]], [scopeOf('site', 2)], false],
    'site 1 cannot give company' => [[['site', 1]], [scopeOf('company')], false],
    'site 1 cannot give project' => [[['site', 1]], [scopeOf('project', 1)], false],
    'all requested scopes must be covered' => [[['site', 1]], [scopeOf('site', 1), scopeOf('site', 2)], false],
    'resource type must match' => [[['resource', 'batch', 4]], [scopeOf('resource', 4, 'vacancy')], false],
    'resource match' => [[['resource', 'batch', 4]], [scopeOf('resource', 4, 'batch')], true],
]);

it('requires a scope reference where the type needs one, and a valid window', function () {
    $actor = assigner();
    $user = User::factory()->create();
    $role = Rbac::role('viewer', ['PAY.view']);

    expect(fn () => assign($actor, $user, $role, [scopeOf('site')]))->toThrow(ValidationException::class);
    expect(fn () => assign($actor, $user, $role, [scopeOf('galaxy', 1)]))->toThrow(ValidationException::class);
    expect(fn () => assign($actor, $user, $role, []))->toThrow(ValidationException::class);
    expect(fn () => assign($actor, $user, $role, from: '2026-06-10', to: '2026-06-01'))->toThrow(ValidationException::class);
});

it('only assigns active versions of live roles to Active accounts', function () {
    $actor = assigner();
    $live = Rbac::role('viewer', ['PAY.view']);
    $revoked = Rbac::role('old', ['PAY.view']);
    $revoked->update(['revoked_at' => now()]);
    $draftOnly = Role::create(['key' => 'draft_only', 'name' => 'd']);

    expect(fn () => assign($actor, User::factory()->create(), $revoked))->toThrow(ValidationException::class);
    expect(fn () => assign($actor, User::factory()->create(), $draftOnly))->toThrow(ValidationException::class);
    expect(fn () => assign($actor, User::factory()->status('inactive')->create(), $live))->toThrow(ValidationException::class);
    expect(assign($actor, User::factory()->create(), $live))->not->toBeNull();
});

it('keeps a future-dated assignment inert until it starts', function () {
    $actor = assigner();
    $user = User::factory()->create();

    assign($actor, $user, Rbac::role('viewer', ['PAY.view']), from: BusinessDate::now()->addDays(5)->toDateString());

    expect(Rbac::evaluator()->decide($user, 'PAY.view')->allowed)->toBeFalse()
        ->and(Rbac::evaluator()->decide($user, 'PAY.view', on: now()->addDays(6))->allowed)->toBeTrue();
});

describe('critical grants need a second person', function () {
    it('holds a critical role as pending, inert, until a different approver approves', function () {
        $actor = assigner();
        $approver = assigner();
        $user = User::factory()->create();
        $role = Rbac::role('payroll_manager', ['PAY.approve']);

        $assignment = assign($actor, $user, $role);

        expect($assignment->status)->toBe('pending_approval')
            ->and(Rbac::evaluator()->decide($user, 'PAY.approve', new ScopedThing([], creator: 999))->allowed)->toBeFalse();

        app(ApproveAssignment::class)->handle($approver, $assignment, 'ap-1');

        expect($assignment->fresh()->status)->toBe('active')->and($assignment->fresh()->approved_by)->toBe($approver->id)
            ->and(Rbac::evaluator()->decide($user->fresh(), 'PAY.approve', new ScopedThing([], creator: 999))->allowed)->toBeTrue();
        expect(AuditLog::where('action', 'rbac.assignment.approved')->sole()->critical)->toBeTrue();
    });

    it('does not let the grantor approve their own grant, nor the grantee approve theirs', function () {
        $actor = assigner();
        $grantee = assigner();
        $role = Rbac::role('payroll_manager', ['PAY.approve']);
        $assignment = assign($actor, $grantee, $role);

        expect(fn () => app(ApproveAssignment::class)->handle($actor, $assignment, 'a1'))->toThrow(SelfApprovalException::class);
        expect(fn () => app(ApproveAssignment::class)->handle($grantee, $assignment, 'a2'))->toThrow(AuthorizationException::class);
        expect($assignment->fresh()->status)->toBe('pending_approval');
    });

    it('requires RBAC.approve and scope coverage for the approver', function () {
        $actor = assigner();
        $noApprove = assigner(permissions: ['RBAC.assign']);
        $siteOnly = assigner([['site', 1]]);
        $role = Rbac::role('payroll_manager', ['PAY.approve']);
        $assignment = assign($actor, User::factory()->create(), $role, [scopeOf('site', 2)]);

        expect(fn () => app(ApproveAssignment::class)->handle($noApprove, $assignment, 'a1'))->toThrow(AuthorizationException::class);
        expect(fn () => app(ApproveAssignment::class)->handle($siteOnly, $assignment, 'a2'))->toThrow(AuthorizationException::class);
    });

    it('lets only one of two concurrent approvers decide (no double decision)', function () {
        $actor = assigner();
        $first = assigner();
        $second = assigner();
        $assignment = assign($actor, User::factory()->create(), Rbac::role('payroll_manager', ['PAY.approve']));

        app(ApproveAssignment::class)->handle($first, $assignment, 'k-first');

        expect(fn () => app(ApproveAssignment::class)->handle($second, $assignment->fresh(), 'k-second'))->toThrow(ValidationException::class);
        expect(fn () => app(RejectAssignment::class)->handle($second, $assignment->fresh(), 'terlambat', 'k-third'))->toThrow(ValidationException::class);
        expect($assignment->fresh()->approved_by)->toBe($first->id)->and($assignment->fresh()->status)->toBe('active');
    });

    it('rejects with a reason and the assignment never takes effect', function () {
        $actor = assigner();
        $approver = assigner();
        $user = User::factory()->create();
        $assignment = assign($actor, $user, Rbac::role('payroll_manager', ['PAY.approve']));

        app(RejectAssignment::class)->handle($approver, $assignment, 'tidak sesuai tugas', 'rj-1');

        expect($assignment->fresh()->status)->toBe('rejected')
            ->and(Rbac::evaluator()->decide($user, 'PAY.approve', new ScopedThing([], creator: 999))->allowed)->toBeFalse();
    });

    it('treats any field grant as critical as well', function () {
        $actor = assigner();
        $role = Rbac::role('hr_with_salary', ['PAY.view'], ['employee.salary' => 'view']);

        expect(assign($actor, User::factory()->create(), $role)->status)->toBe('pending_approval');
    });

    it('can skip approval only through the decision parameter', function () {
        $actor = assigner();
        SystemParameter::create(['key' => 'rbac.critical_grant_requires_approval', 'value' => false, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        expect(assign($actor, User::factory()->create(), Rbac::role('payroll_manager', ['PAY.approve']))->status)->toBe('active');
    });
});

describe('revocation', function () {
    it('takes effect on the very next evaluation and signs the user out', function () {
        $actor = assigner();
        $user = User::factory()->create();
        $assignment = assign($actor, $user, Rbac::role('viewer', ['PAY.view']));
        $epoch = $user->fresh()->session_epoch;
        expect(Rbac::evaluator()->decide($user->fresh(), 'PAY.view')->allowed)->toBeTrue();

        app(RevokeAssignment::class)->handle($actor, $assignment, 'selesai tugas', 'rv-1');

        expect(Rbac::evaluator()->decide($user->fresh(), 'PAY.view')->allowed)->toBeFalse()
            ->and($assignment->fresh()->status)->toBe('revoked')->and($assignment->fresh()->revoked_by)->toBe($actor->id)
            ->and($user->fresh()->session_epoch)->toBe($epoch + 1);
        expect(AuditLog::where('action', 'rbac.assignment.revoked')->sole()->metadata)->toMatchArray(['reason' => 'selesai tugas']);
    });

    it('requires RBAC.revoke with coverage of the assignment scope', function () {
        $actor = assigner();
        $siteOnly = assigner([['site', 1]]);
        $nobody = User::factory()->create();
        $assignment = assign($actor, User::factory()->create(), Rbac::role('viewer', ['PAY.view']), [scopeOf('site', 2)]);

        expect(fn () => app(RevokeAssignment::class)->handle($nobody, $assignment, 'x', 'k1'))->toThrow(AuthorizationException::class);
        expect(fn () => app(RevokeAssignment::class)->handle($siteOnly, $assignment, 'x', 'k2'))->toThrow(AuthorizationException::class);
        expect($assignment->fresh()->status)->toBe('active');
    });

    it('is a conflict, not a second effect, when revoked twice', function () {
        $actor = assigner();
        $assignment = assign($actor, User::factory()->create(), Rbac::role('viewer', ['PAY.view']));
        app(RevokeAssignment::class)->handle($actor, $assignment, 'x', 'k1');

        expect(fn () => app(RevokeAssignment::class)->handle($actor, $assignment->fresh(), 'x', 'k2'))->toThrow(ValidationException::class);
        expect(app(RevokeAssignment::class)->handle($actor, $assignment->fresh(), 'x', 'k1'))->toBeNull();
        expect(AuditLog::where('action', 'rbac.assignment.revoked')->count())->toBe(1);
    });
});

it('creates one assignment per idempotency key', function () {
    $actor = assigner();
    $user = User::factory()->create();
    $role = Rbac::role('viewer', ['PAY.view']);

    $first = assign($actor, $user, $role, key: 'form-1');
    $second = assign($actor, $user, $role, key: 'form-1');

    expect($first)->not->toBeNull()->and($second)->toBeNull()
        ->and(RoleAssignment::where('user_id', $user->id)->where('role_id', $role->id)->count())->toBe(1);
});

it('rejects an identical overlapping assignment', function () {
    $actor = assigner();
    $user = User::factory()->create();
    $role = Rbac::role('viewer', ['PAY.view']);
    assign($actor, $user, $role, [scopeOf('site', 1)]);

    expect(fn () => assign($actor, $user, $role, [scopeOf('site', 1)]))->toThrow(ValidationException::class);
    expect(assign($actor, $user, $role, [scopeOf('site', 2)]))->not->toBeNull();
});
