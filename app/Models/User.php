<?php

namespace App\Models;

use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Enums\UserStatus;
use App\Support\Scope\ScopedResource;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Pengguna. Tidak ada hard delete (aturan 9): akun dinonaktifkan lewat status.
 * Kolom keamanan (status, MFA, epoch) hanya diubah lewat Action, bukan mass assignment.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasLocalePreference, ScopedResource
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /** Bahasa surel/notifikasi mengikuti penerima (CLAUDE.md i18n). */
    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Atribut scope akun sebagai OBJEK yang dikelola (nonaktifkan, reset password). Sampai EMP/ASN ada
     * (TODO EMP/ASN: unit, region, project, site dari penempatan aktif), hanya scope company, own, dan
     * bawahan yang bisa cocok; scope unit/site/proyek menolak (default deny).
     */
    public function scopeAttributes(): array
    {
        return ['owner_user_id' => $this->getKey(), 'subject_user_id' => $this->getKey()];
    }

    public function hasConfirmedMfa(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'account_type' => AccountType::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'must_change_password' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'session_epoch' => 'integer',
            'permission_version' => 'integer',
        ];
    }
}
