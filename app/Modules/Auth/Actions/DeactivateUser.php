<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\UserStatus;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menonaktifkan akun (Active -> Inactive). Efeknya langsung: semua sesi dihapus (driver database),
 * remember token diganti, session_epoch naik (sesi lama ditolak EnsureAccountActive), token API dicabut bila ada.
 * Perlu AUTH.deactivate dan mengikuti scope grant atas akun itu; tidak boleh menonaktifkan diri sendiri.
 */
class DeactivateUser
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, User $user, string $reason, string $key): ?User
    {
        Gate::forUser($actor)->authorize('AUTH.deactivate', $user);

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['user' => __('auth::auth.cannot_change_own_status')]);
        }

        $result = null;

        $this->once($key, function () use ($actor, $user, $reason, &$result) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($locked->status !== UserStatus::Active) {
                throw ValidationException::withMessages(['status' => __('auth::auth.status_transition_invalid')]);
            }

            $this->revoke($locked, $reason, $actor);

            $result = $locked->fresh();
        });

        return $result;
    }

    /** Efek penonaktifan pada baris yang sudah dikunci. Otorisasi adalah tanggung jawab pemanggil (halaman akun atau offboarding). */
    public function revoke(User $locked, string $reason, User|int|null $actor): void
    {
        $locked->forceFill([
            'status' => UserStatus::Inactive, 'status_changed_at' => now(), 'status_reason' => mb_substr($reason, 0, 255),
            'session_epoch' => $locked->session_epoch + 1, 'permission_version' => $locked->permission_version + 1,
            'remember_token' => Str::random(60),
        ])->save();

        SessionRevoker::forUser($locked);

        // Token API (mis. Sanctum) dicabut bila paketnya terpasang.
        if (method_exists($locked, 'tokens')) {
            $locked->tokens()->delete();
        }

        $this->audit->record('auth.account.deactivated', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);
    }
}
