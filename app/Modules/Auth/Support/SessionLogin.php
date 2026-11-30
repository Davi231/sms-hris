<?php

namespace App\Modules\Auth\Support;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\SessionMfaContext;
use Illuminate\Support\Facades\Auth;

/** Membuat sesi login (sesi baru, epoch, penanda MFA) di satu tempat. */
class SessionLogin
{
    public function __construct(private readonly AuditLogger $audit, private readonly PendingMfaLogin $pending) {}

    public function complete(User $user, bool $remember, bool $mfaVerified): void
    {
        Auth::login($user, $remember);
        session()->regenerate();
        session()->put('auth.epoch', $user->session_epoch);

        if ($mfaVerified) {
            session()->put(SessionMfaContext::SESSION_KEY, $user->getKey());
        }

        $this->pending->clear();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('auth.login', actor: $user, object: $user, metadata: ['mfa' => $mfaVerified]);
    }

    /** Menandai sesi yang sudah login sebagai lolos MFA. */
    public function markMfaVerified(User $user): void
    {
        session()->regenerate();
        session()->put(SessionMfaContext::SESSION_KEY, $user->getKey());
    }
}
