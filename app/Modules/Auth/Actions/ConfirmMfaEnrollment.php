<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** AUTH-004: mengaktifkan MFA setelah kode pertama benar; mengembalikan recovery code (ditampilkan SEKALI). */
class ConfirmMfaEnrollment
{
    public function __construct(private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /** @return list<string>|null recovery code asli, atau null bila kode salah */
    public function handle(User $user, string $code): ?array
    {
        if ($user->hasConfirmedMfa() || $user->two_factor_secret === null) {
            return null;
        }

        $step = (new Google2FA)->verifyKeyNewer($user->two_factor_secret, preg_replace('/\s+/', '', $code), 0, $this->parameters->get('auth.mfa.totp_window'));

        if ($step === false) {
            $this->audit->record('auth.mfa.enroll.failed', actor: $user, object: $user, result: 'denied');

            return null;
        }

        $plain = collect(range(1, $this->parameters->get('auth.mfa.recovery_codes'))) // TODO-DEC-08
            ->map(fn () => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)))->all();

        DB::transaction(function () use ($user, $step, $plain) {
            $user->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_timestep' => $step,
                'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $plain),
            ])->save();

            $this->audit->record('auth.mfa.enrolled', actor: $user, object: $user, critical: true);
        });

        return $plain;
    }
}
