<?php

use App\Models\User;
use App\Modules\Auth\Actions\BeginMfaEnrollment;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditLog;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/helpers.php';

// MFA admin berada di belakang parameter CFG auth.admin_mfa_required (default false). Di sini DIAKTIFKAN.
beforeEach(fn () => SystemParameter::create(['key' => 'auth.admin_mfa_required', 'value' => true, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']));

/*
| AUTH-004 MFA admin (TOTP + recovery code). Login administratif butuh faktor kedua;
| OTP/rahasia tidak pernah masuk log.
*/

function mfaUser(bool $enrolled = true, string $password = 'kata-sandi-panjang-1'): User
{
    $user = authTestUser($password, ['PORTAL.management'], mfaRole: true);

    if ($enrolled) {
        $secret = (new Google2FA)->generateSecretKey();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => [Hash::make('abcde-fghij'), Hash::make('klmno-pqrst')]])->save();
    }

    return $user->fresh();
}

function otpFor(User $user): string
{
    return (new Google2FA)->getCurrentOtp($user->two_factor_secret);
}

function passwordStep(User $user)
{
    return test()->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1']);
}

it('holds back the session after the password step when a held role requires MFA', function () {
    $user = mfaUser();

    passwordStep($user)->assertRedirect(route('mfa.challenge'));

    $this->assertGuest();
    $this->get(route('management.home'))->assertRedirect(route('login'));
});

it('sends an administrator without MFA to enrolment instead of the portal', function () {
    $user = mfaUser(enrolled: false);

    passwordStep($user)->assertRedirect(route('mfa.setup'));
    $this->assertGuest();
});

it('completes the login with a valid TOTP and unlocks the portal', function () {
    $user = mfaUser();
    passwordStep($user);

    $this->post(route('mfa.verify'), ['code' => otpFor($user)])->assertRedirect(route('management.home'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('management.home'))->assertOk();
    expect(AuditLog::where('action', 'auth.mfa.verified')->count())->toBe(1);
});

it('rejects a wrong code and keeps the user signed out', function () {
    $user = mfaUser();
    passwordStep($user);

    $this->post(route('mfa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('rejects a replayed TOTP code', function () {
    $user = mfaUser();
    $code = otpFor($user);

    passwordStep($user);
    $this->post(route('mfa.verify'), ['code' => $code])->assertRedirect(route('management.home'));
    $this->post(route('logout'));

    passwordStep($user);
    $this->post(route('mfa.verify'), ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('accepts a recovery code exactly once', function () {
    $user = mfaUser();
    passwordStep($user);

    $this->post(route('mfa.verify'), ['code' => 'abcde-fghij'])->assertRedirect(route('management.home'));
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(1);
    $this->post(route('logout'));

    passwordStep($user);
    $this->post(route('mfa.verify'), ['code' => 'abcde-fghij'])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('throttles wrong codes', function () {
    $user = mfaUser();
    passwordStep($user);

    foreach (range(1, 5) as $_) {
        $this->post(route('mfa.verify'), ['code' => '111111']);
    }

    $this->post(route('mfa.verify'), ['code' => otpFor($user)])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('enrols: stores the secret encrypted, confirms with a code, and shows recovery codes once', function () {
    $user = mfaUser(enrolled: false);
    passwordStep($user);

    $this->get(route('mfa.setup'))->assertOk()->assertSee('<svg', false);
    $secret = $user->fresh()->two_factor_secret;
    expect($secret)->not->toBeNull()->and(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))->not->toBe($secret);

    $this->post(route('mfa.confirm'), ['code' => '123456'])->assertSessionHasErrors('code');
    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();

    $response = $this->post(route('mfa.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect(route('mfa.recovery'));

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull()->and($user->fresh()->two_factor_recovery_codes)->toHaveCount(8);
    $this->assertAuthenticatedAs($user);
    $this->get(route('mfa.recovery'))->assertOk()->assertSee('-');
    $this->get(route('mfa.recovery'))->assertRedirect(); // ditampilkan sekali saja
    $this->get(route('management.home'))->assertOk();
});

it('stores recovery codes only as hashes', function () {
    $user = mfaUser(enrolled: false);
    passwordStep($user);
    $this->get(route('mfa.setup'));
    $this->post(route('mfa.confirm'), ['code' => (new Google2FA)->getCurrentOtp($user->fresh()->two_factor_secret)]);

    foreach ($user->fresh()->two_factor_recovery_codes as $stored) {
        expect(strlen($stored))->toBeGreaterThan(40)->and(str_starts_with($stored, '$2'))->toBeTrue();
    }
});

it('does not let a confirmed enrolment be started again', function () {
    $user = mfaUser();

    expect(fn () => app(BeginMfaEnrollment::class)->handle($user))->toThrow(LogicException::class);
});

it('blocks a mid-session administrator (role added after login) until MFA is verified', function () {
    $user = mfaUser();

    $this->actingAs($user)->get(route('management.home'))->assertRedirect(route('mfa.challenge'));
    $this->post(route('mfa.verify'), ['code' => otpFor($user)])->assertRedirect();
    $this->get(route('management.home'))->assertOk();
});

it('never lets a remember-me cookie skip the second factor', function () {
    $user = mfaUser();

    // Sesi baru dari recaller: tidak ada penanda MFA terverifikasi.
    $this->actingAs($user)->withSession(['auth.epoch' => $user->session_epoch])->get(route('management.home'))->assertRedirect(route('mfa.challenge'));
});

it('does not put OTP codes, secrets or recovery codes into logs or the audit trail', function () {
    $messages = [];
    Event::listen(MessageLogged::class, function ($e) use (&$messages) {
        $messages[] = $e->message.' '.json_encode($e->context);
    });

    $user = mfaUser();
    $code = otpFor($user);
    passwordStep($user);
    $this->post(route('mfa.verify'), ['code' => '999999']);
    $this->post(route('mfa.verify'), ['code' => $code]);

    $haystack = json_encode(AuditLog::all()->toArray()).implode(' ', $messages);
    foreach ([$code, '999999', $user->two_factor_secret, 'abcde-fghij'] as $secret) {
        expect($haystack)->not->toContain($secret);
    }
});

it('requires a pending password step before the challenge page', function () {
    $this->get(route('mfa.challenge'))->assertRedirect(route('login'));
    $this->get(route('mfa.setup'))->assertRedirect(route('login'));
});

it('expires a pending password step', function () {
    $user = mfaUser();
    passwordStep($user);

    $this->travel(11)->minutes();

    $this->post(route('mfa.verify'), ['code' => otpFor($user)])->assertRedirect(route('login'));
    $this->assertGuest();
});
