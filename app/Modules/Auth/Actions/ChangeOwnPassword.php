<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Ganti password sendiri (Profil). Butuh password lama (dibatasi percobaannya), password baru memenuhi
 * kebijakan dan berbeda dari yang lama; sesi LAIN dicabut (session_epoch naik, baris sesi lain dihapus),
 * remember token diganti, dan wajib-ganti dibersihkan.
 */
class ChangeOwnPassword
{
    public function __construct(private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /** @param string|null $keepSessionId ID sesi perangkat ini (dipertahankan) */
    public function handle(User $user, string $current, string $new, ?string $keepSessionId = null): User
    {
        $key = 'pwchange:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, $this->parameters->get('auth.login.max_attempts'))) { // TODO-DEC-08
            throw ValidationException::withMessages(['current_password' => __('auth::auth.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        if (! Hash::check($current, $user->password)) {
            RateLimiter::hit($key, $this->parameters->get('auth.login.lockout_minutes') * 60);
            $this->audit->record('auth.password.change_failed', actor: $user, object: $user, result: 'denied');

            throw ValidationException::withMessages(['current_password' => __('auth::auth.profile.current_wrong')]);
        }

        Validator::make(['password' => $new], ['password' => [Password::min($this->parameters->get('auth.password.min_length'))->max(128)]], attributes: ['password' => __('auth::auth.password')])->validate(); // TODO-DEC-08

        if (Hash::check($new, $user->password)) {
            throw ValidationException::withMessages(['password' => __('auth::auth.profile.same_password')]);
        }

        RateLimiter::clear($key);

        return DB::transaction(function () use ($user, $new, $keepSessionId) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $locked->password = $new;
            $locked->forceFill([
                'must_change_password' => false, 'password_changed_at' => now(),
                'session_epoch' => $locked->session_epoch + 1, 'remember_token' => Str::random(60),
            ])->save();

            SessionRevoker::forUser($locked, $keepSessionId);
            $this->audit->record('auth.password.changed', actor: $locked, object: $locked, critical: true);

            return $locked;
        });
    }
}
