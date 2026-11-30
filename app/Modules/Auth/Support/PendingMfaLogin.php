<?php

namespace App\Modules\Auth\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Langkah antara "password benar" dan "sesi dibuat" untuk akun administratif. Selama menunggu,
 * pengguna BELUM login (Auth::check() false). Berlaku 10 menit.
 */
class PendingMfaLogin
{
    public const KEY = 'auth.mfa_pending';

    public const TTL_SECONDS = 600;

    public function start(User $user, bool $remember): void
    {
        session()->regenerate();
        session()->put(self::KEY, ['user_id' => $user->getKey(), 'remember' => $remember, 'at' => now()->getTimestamp()]);
    }

    /** User yang sedang diuji MFA: pending (belum login) atau, bila sudah login tetapi belum terverifikasi, user yang login. */
    public function user(): ?User
    {
        $pending = session(self::KEY);

        if (is_array($pending)) {
            if (now()->getTimestamp() - $pending['at'] > self::TTL_SECONDS) {
                $this->clear();
            } else {
                return User::find($pending['user_id']);
            }
        }

        return Auth::user();
    }

    public function isPending(): bool
    {
        return is_array(session(self::KEY)) && ! Auth::check();
    }

    public function remember(): bool
    {
        return (bool) (session(self::KEY)['remember'] ?? false);
    }

    public function clear(): void
    {
        session()->forget(self::KEY);
    }
}
