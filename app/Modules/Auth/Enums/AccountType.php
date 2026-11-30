<?php

namespace App\Modules\Auth\Enums;

/** Pelamar dipisahkan dari staf/employee (CLAUDE.md aturan 12). */
enum AccountType: string
{
    case Staff = 'staff';
    case Applicant = 'applicant';

    public function label(): string
    {
        return __('auth::auth.type.'.$this->value);
    }
}
