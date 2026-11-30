<?php

namespace App\Modules\Performance;

use Illuminate\Validation\ValidationException;

/** Isian bersama aksi PER. */
final class PerRules
{
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('per::per.errors.'.$key, $replace)]);
    }

    public static function text(mixed $value, string $field, int $max): ?string
    {
        $text = trim((string) (is_scalar($value) ? $value : ''));

        if (mb_strlen($text) > $max) {
            self::fail($field, 'too_long', ['max' => $max]);
        }

        return $text === '' ? null : $text;
    }

    public static function reason(mixed $value, string $field = 'reason'): string
    {
        return self::text($value, $field, 500) ?? self::fail($field, 'required');
    }

    /** Nilai manual 0 sampai batas, paling banyak 2 desimal; kosong = belum diisi. */
    public static function score(mixed $value, float $max): ?float
    {
        $text = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

        if ($text === '') {
            return null;
        }

        if (! preg_match('/^\d{1,4}(\.\d{1,2})?$/', $text) || (float) $text > $max) {
            self::fail('manual_score', 'score', ['max' => (int) $max]);
        }

        return (float) $text;
    }
}
