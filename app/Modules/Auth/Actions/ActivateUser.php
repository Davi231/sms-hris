<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\UserStatus;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Mengaktifkan kembali akun (Inactive -> Active). Perlu AUTH.activate dan mengikuti scope grant. */
class ActivateUser
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, User $user, string $reason, string $key): ?User
    {
        Gate::forUser($actor)->authorize('AUTH.activate', $user);

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['user' => __('auth::auth.cannot_change_own_status')]);
        }

        $result = null;

        $this->once($key, function () use ($actor, $user, $reason, &$result) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($locked->status !== UserStatus::Inactive) {
                throw ValidationException::withMessages(['status' => __('auth::auth.status_transition_invalid')]);
            }

            $locked->forceFill([
                'status' => UserStatus::Active, 'status_changed_at' => now(), 'status_reason' => mb_substr($reason, 0, 255),
                'permission_version' => $locked->permission_version + 1,
            ])->save();

            $this->audit->record('auth.account.activated', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
