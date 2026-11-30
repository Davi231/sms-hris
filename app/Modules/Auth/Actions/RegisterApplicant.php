<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Auth\Events\ApplicantRegistered;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Pendaftaran pelamar Career: sederhana, tanpa verifikasi email (CLAUDE.md "Keputusan pengguna yang menyimpang
 * dari PRD"). Akun langsung Active; pembatasan percobaan dan honeypot ada di lapisan HTTP. Pelamar dipisahkan
 * dari employee (account_type applicant). Role Applicant diberikan listener RBAC.
 */
class RegisterApplicant
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $name, string $email, string $password, ?string $locale = null): User
    {
        $user = DB::transaction(function () use ($name, $email, $password, $locale) {
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill([
                'status' => UserStatus::Active, 'account_type' => AccountType::Applicant,
                'locale' => $locale, 'password_changed_at' => now(), 'status_changed_at' => now(),
            ])->save();

            $this->audit->record('auth.register', actor: $user, object: $user);

            return $user;
        });

        ApplicantRegistered::dispatch($user);

        return $user;
    }
}
