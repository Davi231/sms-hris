<?php

namespace App\Support\Concurrency;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * UX-14: sidik isi record yang sedang diubah. Formulir ubah membawanya (field `version`), dan Action membandingkannya SETELAH baris dikunci;
 * bila sudah berubah, simpanan ditolak sebagai konflik, bukan menimpa diam-diam. Untuk data berversi (kuota, geofence, hubungan kerja, ...)
 * sidik dihitung dari seluruh kumpulan versinya. Nilai berupa HMAC, jadi isi record (termasuk yang terenkripsi) tidak dapat dibaca darinya.
 */
final class RecordVersion
{
    /** @param Model|iterable<Model>|null ...$records */
    public static function of(Model|iterable|null ...$records): string
    {
        $rows = [];

        foreach ($records as $record) {
            foreach ($record instanceof Model ? [$record] : ($record ?? []) as $model) {
                // Kolom hitungan (withCount) bukan isi record.
                $attributes = array_filter($model->getAttributes(), fn (string $key) => ! str_ends_with($key, '_count'), ARRAY_FILTER_USE_KEY);
                ksort($attributes);
                $rows[$model::class.':'.$model->getKey()] = array_map(fn ($value) => $value === null ? null : (string) $value, $attributes);
            }
        }

        ksort($rows);

        return hash_hmac('sha256', serialize($rows), (string) config('app.key'));
    }

    /**
     * @param  string|null  $expected  versi dari formulir; null = pemanggil bukan formulir (mis. proses internal)
     * @param  Model|iterable<Model>|null  ...$current  keadaan sekarang, dibaca dengan row lock
     *
     * @throws ValidationException
     */
    public static function assert(?string $expected, Model|iterable|null ...$current): void
    {
        if ($expected !== null && ! hash_equals(self::of(...$current), $expected)) {
            throw ValidationException::withMessages(['version' => __('common.errors.stale')]);
        }
    }
}
