<?php

namespace App\Modules\Auth\Support;

use App\Modules\Config\Parameters;
use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    /** TODO-DEC-08: hanya panjang minimum yang ditetapkan sementara; komposisi huruf/angka/simbol belum diputuskan. */
    public static function rules(): array
    {
        return ['required', 'confirmed', Password::min(app(Parameters::class)->get('auth.password.min_length'))->max(128)];
    }
}
