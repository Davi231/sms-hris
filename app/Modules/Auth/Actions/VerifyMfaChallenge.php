<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * AUTH-004: memeriksa kode TOTP (sekali pakai per langkah waktu) atau recovery code (sekali pakai).
 * Kode tidak pernah dicatat atau dikirim kembali ke halaman.
 */
class VerifyMfaChallenge
{
    public function __construct(private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    public function handle(User $user, string $input): bool
    {
        $key = 'mfa:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, $this->parameters->get('auth.mfa.max_attempts'))) { // TODO-DEC-08
            $this->audit->record('auth.mfa.failed', actor: $user, object: $user, result: 'denied', metadata: ['reason' => 'throttled']);

            return false;
        }

        $code = strtolower(preg_replace('/\s+/', '', $input));

        if ($this->verifyTotp($user, $code) || $this->consumeRecoveryCode($user, $code)) {
            RateLimiter::clear($key);
            $this->audit->record('auth.mfa.verified', actor: $user, object: $user);

            return true;
        }

        RateLimiter::hit($key, 60);
        $this->audit->record('auth.mfa.failed', actor: $user, object: $user, result: 'denied', metadata: ['reason' => 'wrong_code']);

        return false;
    }

    private function verifyTotp(User $user, string $code): bool
    {
        if (! preg_match('/^\d{6}$/', $code) || $user->two_factor_secret === null) {
            return false;
        }

        $step = (new Google2FA)->verifyKeyNewer(
            $user->two_factor_secret, $code, $user->two_factor_last_timestep ?? 0,
            $this->parameters->get('auth.mfa.totp_window'), // TODO-DEC-08
        );

        if ($step === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_timestep' => $step])->save(); // anti-replay

        return true;
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
