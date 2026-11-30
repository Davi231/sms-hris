<?php

namespace App\Support\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Kunci idempotensi untuk aksi yang mengubah status final atau uang (PRD aturan 6).
 * Kunci dicatat dalam transaksi yang sama dengan efeknya: bila efek gagal, kunci
 * ikut batal sehingga percobaan ulang boleh jalan. Kunci berlaku per kelas aksi.
 *
 * Pemakaian di Action:
 *   return $this->once($request->idempotencyKey, fn () => $this->pay($batch));
 *
 * TODO: kebijakan retensi/pembersihan tabel idempotency_keys.
 */
trait Idempotent
{
    /**
     * @return bool true bila efek dijalankan; false bila kunci sudah pernah dipakai
     */
    protected function once(string $key, Closure $effect): bool
    {
        return DB::transaction(function () use ($key, $effect): bool {
            $inserted = DB::table('idempotency_keys')->insertOrIgnore([
                'scope' => static::class,
                'idempotency_key' => $key,
                'created_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $effect();

            return true;
        });
    }
}
