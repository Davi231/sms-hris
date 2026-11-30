<?php

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Events\ApplicantRegistered;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Rbac\Actions\EffectivePermissionPreview;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\Rbac;
use Tests\Support\ScopedThing;

/*
| RBAC-004 preview effective permission (memakai evaluator yang sama), penugasan otomatis
| role Applicant, dan bootstrap Super Admin pertama lewat konsol.
*/

function previewer(): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('previewer-'.$user->id, ['RBAC.preview']));

    return $user;
}

it('lists each assignment separately with its own scope, permissions and fields', function () {
    $target = User::factory()->create();
    Rbac::grant($target, Rbac::role('approver', ['PAY.approve'], ['employee.salary' => 'view']), [['site', 1]]);
    Rbac::grant($target, Rbac::role('viewer', ['PAY.view']), [['company']]);

    $preview = app(EffectivePermissionPreview::class)->handle(previewer(), $target);

    expect($preview['assignments'])->toHaveCount(2);
    $approver = collect($preview['assignments'])->firstWhere('role', 'approver');
    $viewer = collect($preview['assignments'])->firstWhere('role', 'viewer');
    expect(collect($approver['permissions'])->pluck('key')->all())->toBe(['PAY.approve'])
        ->and($approver['scopes'])->toBe(['Site #1'])
        ->and($approver['fields'])->toBe(['employee.salary' => 'view'])
        ->and(collect($viewer['permissions'])->pluck('key')->all())->toBe(['PAY.view'])
        ->and($viewer['scopes'])->toBe(['Perusahaan']);
});

it('hides what is not in force on the chosen date and shows pending grants separately', function () {
    $target = User::factory()->create();
    Rbac::grant($target, Rbac::role('future', ['PAY.view']), from: BusinessDate::now()->addMonth()->toDateString());
    Rbac::grant($target, Rbac::role('pending', ['PAY.approve']), status: 'pending_approval');
    Rbac::grant($target, Rbac::role('gone', ['TAX.view']), to: BusinessDate::now()->subDay()->toDateString());

    $now = app(EffectivePermissionPreview::class)->handle(previewer(), $target);
    $later = app(EffectivePermissionPreview::class)->handle(previewer(), $target, now()->addMonths(2));

    expect($now['assignments'])->toBe([])->and(collect($now['pending'])->pluck('role')->all())->toBe(['pending'])
        ->and(collect($later['assignments'])->pluck('role')->all())->toBe(['future']);
});

it('answers "can they do X on this object?" exactly like the evaluator', function () {
    $target = User::factory()->create();
    Rbac::grant($target, Rbac::role('approver', ['PAY.approve']), [['site', 1]]);
    Rbac::grant($target, Rbac::role('viewer', ['PAY.view', 'ATT.view']), [['site', 2]]);
    $viewer = previewer();
    $preview = app(EffectivePermissionPreview::class);

    foreach (['PAY.approve', 'PAY.view', 'ATT.view', 'TAX.view'] as $permission) {
        foreach ([1, 2, 3] as $site) {
            $thing = new ScopedThing(['site' => $site], creator: 999);
            $real = Rbac::evaluator()->simulate($target, $permission, $thing, null, ['ignore_mfa' => true]);
            $answer = $preview->check($viewer, $target, $permission, ['site' => $site, 'creator' => 999]);

            expect($answer['allowed'])->toBe($real->allowed, "{$permission} @ site {$site}");
        }
    }
});

it('reports the MFA requirement of the target instead of applying it to the previewer session', function () {
    SystemParameter::create(['key' => 'auth.admin_mfa_required', 'value' => true, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
    $target = User::factory()->create();
    Rbac::grant($target, Rbac::role('payroll', ['PAY.view'], mfa: true));

    $preview = app(EffectivePermissionPreview::class)->handle(previewer(), $target);

    expect($preview['mfa_required'])->toBeTrue()
        ->and(app(EffectivePermissionPreview::class)->check(previewer(), $target, 'PAY.view', [])['allowed'])->toBeTrue();
});

it('needs RBAC.preview, writes no decision audit, and records that someone looked', function () {
    $target = User::factory()->create();
    Rbac::grant($target, Rbac::role('viewer', ['PAY.view']));
    $nobody = User::factory()->create();

    expect(fn () => app(EffectivePermissionPreview::class)->handle($nobody, $target))->toThrow(AuthorizationException::class);

    AuditLog::query()->count();
    app(EffectivePermissionPreview::class)->handle(previewer(), $target);

    expect(AuditLog::where('action', 'access.critical')->count())->toBe(0)
        ->and(AuditLog::where('action', 'rbac.preview')->count())->toBe(1);
});

describe('applicant role on registration', function () {
    it('grants the Applicant role with own scope when an applicant registers', function () {
        $role = Rbac::role('applicant', ['CAR.view', 'CAR.apply', 'CAR.track', 'PORTAL.career']);
        $user = User::factory()->create(['account_type' => 'applicant']);

        ApplicantRegistered::dispatch($user);

        $assignment = RoleAssignment::where('user_id', $user->id)->where('role_id', $role->id)->sole();
        expect($assignment->status)->toBe('active')->and($assignment->scopes->pluck('scope_type')->all())->toBe(['own']);
        expect(Rbac::evaluator()->decide($user->fresh(), 'PORTAL.career')->allowed)->toBeTrue();
    });

    it('does nothing for staff accounts and does not duplicate', function () {
        Rbac::role('applicant', ['PORTAL.career']);
        $staff = User::factory()->create();
        $applicant = User::factory()->create(['account_type' => 'applicant']);

        ApplicantRegistered::dispatch($staff);
        ApplicantRegistered::dispatch($applicant);
        ApplicantRegistered::dispatch($applicant);

        expect(RoleAssignment::where('user_id', $staff->id)->count())->toBe(0)
            ->and(RoleAssignment::where('user_id', $applicant->id)->count())->toBe(1);
    });

    it('does not break registration when the Applicant role is not live yet (draft seed)', function () {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create(['account_type' => 'applicant']);

        ApplicantRegistered::dispatch($user);

        expect(RoleAssignment::where('user_id', $user->id)->count())->toBe(0)->and(AccountType::Applicant->value)->toBe('applicant');
    });
});

describe('rbac:bootstrap-admin', function () {
    it('activates Super Admin and assigns it to an existing user, once', function () {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create(['email' => 'admin@sms-hris.test']);

        expect(Artisan::call('rbac:bootstrap-admin', ['email' => 'admin@sms-hris.test']))->toBe(0);

        $role = Role::where('key', 'super_admin')->sole();
        expect($role->current_version_id)->not->toBeNull()
            ->and(RoleAssignment::where('user_id', $user->id)->where('role_id', $role->id)->where('status', 'active')->count())->toBe(1);
        expect(Rbac::evaluator(mfaVerified: true)->decide($user->fresh(), 'RBAC.assign')->allowed)->toBeTrue()
            ->and(Rbac::evaluator(mfaVerified: true)->decide($user->fresh(), 'PAY.view')->allowed)->toBeFalse();
        expect(AuditLog::where('action', 'rbac.bootstrap')->sole()->critical)->toBeTrue();

        // Kedua kali: ditolak (satu kali saja).
        $other = User::factory()->create(['email' => 'lain@sms-hris.test']);
        expect(Artisan::call('rbac:bootstrap-admin', ['email' => 'lain@sms-hris.test']))->toBe(1);
        expect(RoleAssignment::where('user_id', $other->id)->count())->toBe(0);
    });

    it('fails for an unknown user and does not touch anything', function () {
        $this->seed(RbacSeeder::class);

        expect(Artisan::call('rbac:bootstrap-admin', ['email' => 'hantu@example.test']))->toBe(1);
        expect(Role::where('key', 'super_admin')->sole()->current_version_id)->toBeNull();
    });
});
