<?php

namespace App\Modules\Auth\Support;

use Illuminate\Support\Str;

/** Password sementara dari admin: acak, huruf dan angka. Hanya ditampilkan sekali; tidak pernah disimpan atau dicatat. */
final class TemporaryPassword
{
    public static function make(): string
    {
        return Str::password(12, symbols: false, spaces: false);
    }
}
