<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Support\PendingMfaLogin;
use App\Modules\Auth\Support\SessionLogin;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * AUTH-002. Pesan dan perilaku yang sama untuk: akun tidak ada, password salah, dan akun
 * nonaktif (Inactive). Alasan sebenarnya hanya ke security log.
 * Pembatasan dihitung dari teks identitas + IP, jadi tidak bergantung ada/tidaknya akun.
 */
class AuthenticateUser
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly Parameters $parameters,
        private readonly AuditLogger $audit,
        private readonly AccessEvaluator $evaluator,
        private readonly SessionLogin $sessionLogin,
        private readonly PendingMfaLogin $pending,
    ) {}

    public function handle(string $identity, string $password, bool $remember, string $ip): LoginResult
    {
        $identity = trim($identity);
        $max = $this->parameters->get('auth.login.max_attempts');            // TODO-DEC-08
        $maxIp = $this->parameters->get('auth.login.max_attempts_per_ip');   // TODO-DEC-08
        $decay = $this->parameters->get('auth.login.lockout_minutes') * 60;  // TODO-DEC-08

        $keyIdentity = 'login:'.sha1(Str::lower($identity)).'|'.$ip;
        $keyIp = 'login-ip:'.$ip;

        foreach ([[$keyIdentity, $max], [$keyIp, $maxIp]] as [$key, $limit]) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $this->audit->record('auth.login.failed', result: 'denied', metadata: ['reason' => 'throttled', 'identity_hash' => sha1(Str::lower($identity))]);

                return LoginResult::throttled((int) ceil(RateLimiter::availableIn($key) / 60));
            }
        }

        $user = $this->find($identity);

        // Selalu lakukan satu pemeriksaan hash agar waktu respons tidak membedakan akun ada/tidak.
        $passwordOk = Hash::check($password, $user?->password ?? $this->dummyHash());

        if ($user === null || ! $passwordOk || ! $user->status->canLogin()) {
            RateLimiter::hit($keyIdentity, $decay);
            RateLimiter::hit($keyIp, $decay);

            $this->audit->record('auth.login.failed', actor: $user, object: $user, result: 'denied', metadata: [
                'reason' => match (true) {
                    $user === null => 'unknown_account',
                    ! $passwordOk => 'wrong_password',
                    default => 'account_inactive',
                },
                'identity_hash' => sha1(Str::lower($identity)),
            ]);

            return LoginResult::failed();
        }

        RateLimiter::clear($keyIdentity);

        // Akun administratif: tahan sesi sampai faktor kedua lolos (L.1 langkah 1).
        if ($this->evaluator->requiresMfa($user)) {
            $this->pending->start($user, $remember);

            return LoginResult::mfaRequired($user->hasConfirmedMfa());
        }

        $this->sessionLogin->complete($user, $remember, mfaVerified: false);

        return LoginResult::authenticated($user);
    }

    private function find(string $identity): ?User
    {
        return User::query()
            ->whereRaw('lower(email) = ?', [Str::lower($identity)])
            ->orWhereRaw('lower(username) = ?', [Str::lower($identity)])
            ->first();
    }

    private function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(32));
    }
}
