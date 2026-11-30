<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Mencabut sesi tersimpan milik user (driver database). Pencabutan utama tetap lewat session_epoch. */
final class SessionRevoker
{
    /** @param string|null $exceptSessionId sesi yang dipertahankan (mis. perangkat yang sedang dipakai mengganti password) */
    public static function forUser(User $user, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey());

        if ($exceptSessionId !== null) {
            $query->where('id', '!=', $exceptSessionId);
        }

        $query->delete();
    }
}
