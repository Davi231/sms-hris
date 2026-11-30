<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Auth\Support\TemporaryPassword;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reset password oleh admin berwenang (AUTH.reset_password, mengikuti scope): membuat password sementara yang
 * dikembalikan SEKALI ke pemanggil, tidak disimpan dan tidak masuk log/audit; must_change_password = true;
 * semua sesi dicabut dan remember token diganti. Tidak untuk akun sendiri (pakai Profil).
 */
class ResetUserPassword
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return string|null password sementara; null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, User $user, string $key): ?string
    {
        Gate::forUser($actor)->authorize('AUTH.reset_password', $user);

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['user' => __('auth::auth.cannot_reset_own_password')]);
        }

        $password = null;

        $this->once($key, function () use ($actor, $user, &$password) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($locked->status !== UserStatus::Active) {
                throw ValidationException::withMessages(['status' => __('auth::auth.reset_inactive')]);
            }

            $temporary = TemporaryPassword::make();
            $locked->password = $temporary;
            $locked->forceFill([
                'must_change_password' => true, 'password_changed_at' => null,
                'session_epoch' => $locked->session_epoch + 1, 'remember_token' => Str::random(60),
            ])->save();

            SessionRevoker::forUser($locked);
            $this->audit->record('auth.password.reset_by_admin', actor: $actor, object: $locked, critical: true); // tanpa password

            $password = $temporary;
        });

        return $password;
    }
}
