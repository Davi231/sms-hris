<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditLog;
use App\Support\Scope\DenialReason;
use App\Support\Scope\SubordinateResolver;
use Carbon\CarbonInterface;
use Tests\Support\Rbac;
use Tests\Support\ScopedThing;

/*
| Evaluasi akses L.1 di satu tempat (AccessEvaluator): default deny; permission;
| scope per penugasan (tidak digabung); tanggal efektif; MFA; status akun;
| field; self-approval; feature flag; audit penolakan.
*/

function allows(?User $user, string $permission, ?object $object = null, array $options = [], ?CarbonInterface $on = null, ?bool $mfa = true): bool
{
    return Rbac::evaluator($mfa)->decide($user, $permission, $object, $on, $options)->allowed;
}

function reason(?User $user, string $permission, ?object $object = null, array $options = [], ?bool $mfa = true): ?DenialReason
{
    return Rbac::evaluator($mfa)->decide($user, $permission, $object, null, $options)->reason;
}

describe('default deny', function () {
    it('denies a guest', function () {
        expect(reason(null, 'PAY.view'))->toBe(DenialReason::NoSession);
    });

    it('denies a user without any assignment', function () {
        expect(reason(User::factory()->create(), 'PAY.view'))->toBe(DenialReason::NoPermission);
    });

    it('denies an unknown permission even for a user with grants', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']));

        expect(reason($user, 'PAY.nonexistent'))->toBe(DenialReason::NoPermission);
    });

    it('does not give Super Admin salary access implicitly', function () {
        $admin = User::factory()->create();
        Rbac::grant($admin, Rbac::role('super_admin', ['RBAC.assign', 'CFG.configure', 'AUD.review']));

        expect(allows($admin, 'RBAC.assign'))->toBeTrue()
            ->and(reason($admin, 'PAY.view'))->toBe(DenialReason::NoPermission)
            ->and(reason($admin, 'TAX.view'))->toBe(DenialReason::NoPermission);
    });
});

describe('permission and account', function () {
    it('allows a module-level check when a grant exists (no object)', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']), [['site', 1]]);

        expect(allows($user, 'PAY.view'))->toBeTrue();
    });

    it('rejects Inactive accounts', function (string $status) {
        $user = User::factory()->status($status)->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']));

        expect(reason($user, 'PAY.view'))->toBe(DenialReason::AccountInactive);
    })->with(['inactive']);

    it('rejects when the feature flag is off', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']));
        config(['hris.features.PAY' => false]);

        expect(reason($user, 'PAY.view'))->toBe(DenialReason::FeatureDisabled);
    });
});

describe('scope', function () {
    it('matches site, project, region, unit scopes by the object attributes', function (string $type, int $ref, array $attrs, bool $expected) {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['ATT.view']), [[$type, $ref]]);

        expect(allows($user, 'ATT.view', new ScopedThing($attrs)))->toBe($expected);
    })->with([
        'site match' => ['site', 9, ['site' => 9], true],
        'site other' => ['site', 9, ['site' => 8], false],
        'site list contains' => ['site', 9, ['site' => [3, 9]], true],
        'project match' => ['project', 5, ['project' => 5], true],
        'project other' => ['project', 5, ['project' => 6], false],
        'region match' => ['region', 2, ['region' => 2], true],
        'unit other' => ['unit', 1, ['unit' => 2], false],
        'attribute absent' => ['site', 9, [], false],
    ]);

    it('answers out-of-scope with 404 semantics and no-permission with 403', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['ATT.view']), [['site', 9]]);

        $outOfScope = Rbac::evaluator()->decide($user, 'ATT.view', new ScopedThing(['site' => 8]));
        $noPermission = Rbac::evaluator()->decide($user, 'ATT.approve', new ScopedThing(['site' => 9]));

        expect($outOfScope->reason)->toBe(DenialReason::OutOfScope)->and($outOfScope->toResponse()->status())->toBe(404)
            ->and($noPermission->reason)->toBe(DenialReason::NoPermission)->and($noPermission->toResponse()->status())->toBe(403);
    });

    it('lets company scope reach any object, even one without scope info', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['RPT.view']), [['company']]);

        expect(allows($user, 'RPT.view', new ScopedThing(['site' => 1])))->toBeTrue()
            ->and(allows($user, 'RPT.view', new stdClass))->toBeTrue();
    });

    it('denies a scoped grant on an object that carries no scope information', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['ATT.view']), [['site', 9]]);

        expect(reason($user, 'ATT.view', new stdClass))->toBe(DenialReason::OutOfScope);
    });

    it('matches own scope by owner and resource scope by type and id', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('own', ['PAY.view']), [['own']]);
        Rbac::grant($user, Rbac::role('rec', ['ATS.view']), [['resource', 'vacancy', 4]]);

        expect(allows($user, 'PAY.view', new ScopedThing(['owner_user_id' => $user->id])))->toBeTrue()
            ->and(allows($user, 'PAY.view', new ScopedThing(['owner_user_id' => $user->id + 1])))->toBeFalse()
            ->and(allows($user, 'ATS.view', new ScopedThing(['resource' => ['vacancy' => 4]])))->toBeTrue()
            ->and(allows($user, 'ATS.view', new ScopedThing(['resource' => ['vacancy' => 5]])))->toBeFalse()
            ->and(allows($user, 'ATS.view', new ScopedThing(['resource' => ['batch' => 4]])))->toBeFalse();
    });

    it('denies subordinate scope without a resolver and honours one when bound', function () {
        $manager = User::factory()->create();
        Rbac::grant($manager, Rbac::role('sup', ['LEV.review']), [['subordinates']]);
        $thing = new ScopedThing(['subject_user_id' => 77]);

        expect(allows($manager, 'LEV.review', $thing))->toBeFalse();

        $resolver = new class implements SubordinateResolver
        {
            public function isSubordinate(User $manager, int $subjectUserId, CarbonInterface $on): bool
            {
                return $subjectUserId === 77;
            }
        };

        expect(Rbac::evaluator(true, $resolver)->decide($manager, 'LEV.review', $thing)->allowed)->toBeTrue()
            ->and(Rbac::evaluator(true, $resolver)->decide($manager, 'LEV.review', new ScopedThing(['subject_user_id' => 78]))->allowed)->toBeFalse();
    });

    it('never merges the action of one assignment with the scope of another', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('approver', ['PAY.approve']), [['site', 1]]);      // aksi A, scope sempit
        Rbac::grant($user, Rbac::role('viewer', ['PAY.view']), [['company']]);           // aksi B, scope luas
        $thingAtSite2 = new ScopedThing(['site' => 2], creator: 999);

        expect(allows($user, 'PAY.view', $thingAtSite2))->toBeTrue()                      // scope B + aksi B
            ->and(allows($user, 'PAY.approve', $thingAtSite2))->toBeFalse()               // aksi A tidak meminjam scope B
            ->and(allows($user, 'PAY.approve', new ScopedThing(['site' => 1], creator: 999)))->toBeTrue();
    });
});

describe('effective dating and revocation', function () {
    it('honours the effective window inclusively', function (?string $from, ?string $to, bool $expected) {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']), [['company']], $from, $to);

        expect(allows($user, 'PAY.view', on: Carbon\Carbon::parse('2026-06-15')))->toBe($expected);
    })->with([
        'not started' => ['2026-06-16', null, false],
        'starts today' => ['2026-06-15', null, true],
        'ends today' => ['2026-01-01', '2026-06-15', true],
        'ended yesterday' => ['2026-01-01', '2026-06-14', false],
        'open-ended' => ['2026-01-01', null, true],
    ]);

    it('ignores revoked and pending assignments', function (string $status) {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.view']), status: $status);

        expect(reason($user, 'PAY.view'))->toBe(DenialReason::NoPermission);
    })->with(['revoked', 'pending_approval', 'rejected']);

    it('ignores a revoked role and a role whose version is not active', function () {
        $user = User::factory()->create();
        $role = Rbac::role('r', ['PAY.view']);
        Rbac::grant($user, $role);
        expect(allows($user, 'PAY.view'))->toBeTrue();

        $role->currentVersion->update(['status' => 'superseded']);
        expect(reason($user, 'PAY.view'))->toBe(DenialReason::NoPermission);

        $role->currentVersion->update(['status' => 'active']);
        $role->update(['revoked_at' => now()]);
        expect(reason($user, 'PAY.view'))->toBe(DenialReason::NoPermission);
    });

    it('takes effect on the next evaluation after a revoke (permission_version)', function () {
        $user = User::factory()->create();
        $assignment = Rbac::grant($user, Rbac::role('r', ['PAY.view']));
        $evaluator = Rbac::evaluator();

        expect($evaluator->decide($user, 'PAY.view')->allowed)->toBeTrue();

        $assignment->update(['status' => 'revoked']);
        $user->increment('permission_version');

        expect($evaluator->decide($user->fresh(), 'PAY.view')->allowed)->toBeFalse();
    });
});

describe('MFA (behind the CFG parameter auth.admin_mfa_required)', function () {
    beforeEach(fn () => SystemParameter::create(['key' => 'auth.admin_mfa_required', 'value' => true, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']));

    it('blocks every permission until MFA is verified when a held role requires it', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('payroll', ['PAY.view'], mfa: true));

        expect(reason($user, 'PAY.view', mfa: false))->toBe(DenialReason::MfaRequired)
            ->and(allows($user, 'PAY.view', mfa: true))->toBeTrue();
    });

    it('ignores the role flag completely while the parameter is off (default)', function () {
        SystemParameter::query()->delete();
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('payroll', ['PAY.view'], mfa: true));

        expect(allows($user, 'PAY.view', mfa: false))->toBeTrue();
    });

    it('does not require MFA for roles that do not ask for it', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('employee', ['PAY.view'], mfa: false));

        expect(allows($user, 'PAY.view', mfa: false))->toBeTrue();
    });
});

describe('workflow and self-approval', function () {
    it('rejects approving own transaction and out-of-state transactions', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.approve']));

        expect(reason($user, 'PAY.approve', new ScopedThing([], creator: $user->id)))->toBe(DenialReason::SelfApproval)
            ->and(reason($user, 'PAY.approve', new ScopedThing([], creator: 999, status: 'draft')))->toBe(DenialReason::StatusNotAllowed)
            ->and(reason($user, 'PAY.approve', new ScopedThing([], creator: 999, status: 'approved')))->toBe(DenialReason::StatusNotAllowed)
            ->and(allows($user, 'PAY.approve', new ScopedThing([], creator: 999, status: 'in_review')))->toBeTrue();
    });
});

describe('field access', function () {
    it('requires the field grant on the SAME assignment that grants the permission and scope', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('payroll', ['PAY.view']), [['site', 1]]);
        Rbac::grant($user, Rbac::role('hr_fields', [], ['employee.salary' => 'view']), [['company']]);
        $thing = new ScopedThing(['site' => 1]);

        expect(reason($user, 'PAY.view', $thing, ['field' => 'employee.salary']))->toBe(DenialReason::FieldForbidden);

        $other = User::factory()->create();
        Rbac::grant($other, Rbac::role('payroll2', ['PAY.view'], ['employee.salary' => 'view']), [['site', 1]]);

        expect(allows($other, 'PAY.view', $thing, ['field' => 'employee.salary']))->toBeTrue()
            ->and(reason($other, 'PAY.view', $thing, ['field' => 'employee.bank_account']))->toBe(DenialReason::FieldForbidden);
    });

    it('distinguishes view from edit level', function () {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('r', ['PAY.adjust'], ['employee.salary' => 'view']));

        expect(allows($user, 'PAY.adjust', options: ['field' => 'employee.salary', 'level' => 'view']))->toBeTrue()
            ->and(reason($user, 'PAY.adjust', options: ['field' => 'employee.salary', 'level' => 'edit']))->toBe(DenialReason::FieldForbidden);
    });
});

describe('audit and simulation', function () {
    it('records a denial in the security log without secrets', function () {
        $user = User::factory()->create();

        Rbac::evaluator()->decide($user, 'PAY.view', new ScopedThing(['site' => 3]));

        $log = AuditLog::query()->where('action', 'access.denied')->sole();
        expect($log->result)->toBe('denied')->and($log->actor_id)->toBe($user->id)
            ->and($log->metadata)->toMatchArray(['permission' => 'PAY.view', 'reason' => 'no_permission']);
    });

    it('does not write audit entries when simulating (preview)', function () {
        $user = User::factory()->create();

        Rbac::evaluator()->simulate($user, 'PAY.view', new ScopedThing(['site' => 3]));

        expect(AuditLog::count())->toBe(0);
    });
});
