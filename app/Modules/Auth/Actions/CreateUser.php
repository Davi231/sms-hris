<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Auth\Support\TemporaryPassword;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin/HR membuat akun staf: langsung Active dengan password sementara (tampil sekali, tidak disimpan/dicatat),
 * wajib diganti saat login pertama. Tanpa email dan tanpa aktivasi: identitas diverifikasi lewat proses EMP/onboarding.
 */
class CreateUser
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{user: User, password: string}|null null bila kunci idempotensi sudah dipakai (password tidak bisa ditampilkan lagi) */
    public function handle(User $actor, string $name, string $email, ?string $username, ?string $locale, string $key): ?array
    {
        Gate::forUser($actor)->authorize('AUTH.create');

        $result = null;

        $this->once($key, function () use ($actor, $name, $email, $username, $locale, &$result) {
            $this->assertUnique($email, $username);

            $password = TemporaryPassword::make();
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill([
                'username' => $username ?: null, 'status' => UserStatus::Active, 'account_type' => AccountType::Staff,
                'locale' => $locale, 'must_change_password' => true, 'status_changed_at' => now(),
            ])->save();

            $this->audit->record('auth.account.created', actor: $actor, object: $user, critical: true);

            $result = ['user' => $user, 'password' => $password];
        });

        return $result;
    }

    private function assertUnique(string $email, ?string $username): void
    {
        if (User::withTrashed()->whereRaw('lower(email) = ?', [Str::lower($email)])->exists()) {
            throw ValidationException::withMessages(['email' => __('auth::auth.email_taken')]);
        }

        if ($username !== null && $username !== '' && User::withTrashed()->whereRaw('lower(username) = ?', [Str::lower($username)])->exists()) {
            throw ValidationException::withMessages(['username' => __('auth::auth.username_taken')]);
        }
    }
}
