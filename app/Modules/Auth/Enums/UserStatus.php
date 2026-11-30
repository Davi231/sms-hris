<?php

namespace App\Modules\Auth\Enums;

/**
 * Status akun hanya Active / Inactive (keputusan pemilik proyek, CLAUDE.md "Keputusan pengguna yang
 * menyimpang dari PRD"). Inactive tidak bisa masuk dan sesinya dicabut. Status akun terpisah dari
 * status kerja employee (offboarding menonaktifkan akun).
 */
enum UserStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return __('auth::auth.status.'.$this->value);
    }

    public function canLogin(): bool
    {
        return $this === self::Active;
    }
}
