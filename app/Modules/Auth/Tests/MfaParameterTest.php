<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Support\Scope\AccessEvaluator;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/helpers.php';

/*
| AUTH-004 di belakang parameter CFG auth.admin_mfa_required (default false): kode MFA tetap ada,
| tetapi hanya dipaksa bila parameter menyala. Diuji pada dua keadaan.
*/

function adminWithMfaRole(bool $enrolled = true)
{
    $user = authTestUser(permissions: ['PORTAL.management'], mfaRole: true);

    if ($enrolled) {
        $user->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();
    }

    return $user->fresh();
}

it('is off by default', function () {
    expect(app(Parameters::class)->get('auth.admin_mfa_required'))->toBeFalse();
});

describe('parameter off (default)', function () {
    it('lets an administrator in with the password alone, even if the role asks for MFA', function () {
        $user = adminWithMfaRole();

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('management.home'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('management.home'))->assertOk();
    });

    it('does not make the evaluator or the middleware demand a second factor', function () {
        $user = adminWithMfaRole(enrolled: false);

        $this->actingAs($user)->get(route('management.home'))->assertOk();
        expect(app(AccessEvaluator::class)->requiresMfa($user))->toBeFalse();
    });
});

describe('parameter on', function () {
    beforeEach(fn () => SystemParameter::create(['key' => 'auth.admin_mfa_required', 'value' => true, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']));

    it('holds the session back after the password step', function () {
        $user = adminWithMfaRole();

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('mfa.challenge'));

        $this->assertGuest();
    });

    it('still lets non-administrative roles in without MFA', function () {
        $user = authTestUser(permissions: ['PORTAL.employee'], mfaRole: false);

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('employee.home'));
    });

    it('blocks a signed-in administrator until MFA is verified', function () {
        $user = adminWithMfaRole();

        $this->actingAs($user)->get(route('management.home'))->assertRedirect(route('mfa.challenge'));
    });
});
