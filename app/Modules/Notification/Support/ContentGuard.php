<?php

namespace App\Modules\Notification\Support;

/**
 * Penjaga isi notifikasi (NTF-002, CLAUDE.md aturan 10): tidak boleh memuat nominal atau dokumen/identitas sensitif.
 * Parameter harus ada di daftar template, bukan kunci terlarang, dan nilainya bukan nominal/angka panjang (NIK, rekening).
 */
final class ContentGuard
{
    private const FORBIDDEN_KEYS = ['amount', 'nominal', 'salary', 'gaji', 'nik', 'rekening', 'account', 'bank', 'document', 'dokumen', 'npwp', 'tax', 'pajak', 'attachment', 'password', 'token'];

    /** Nominal (Rp/IDR), pemisah ribuan, atau deret angka panjang (NIK 16 digit, nomor rekening). */
    private const SENSITIVE_VALUE = '/\b(?:rp|idr)\s*\.?\s*\d|\d{1,3}(?:[.,]\d{3})+|\d{9,}/i';

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $allowed
     * @return array{0: array<string, string>, 1: list<string>} [parameter bersih, daftar pelanggaran]
     */
    public static function sanitize(array $params, array $allowed): array
    {
        $clean = [];
        $violations = [];

        foreach ($params as $key => $value) {
            if ($reason = self::violation((string) $key, $value, $allowed)) {
                $violations[] = "{$key}: {$reason}";

                continue;
            }

            $clean[$key] = (string) $value;
        }

        return [$clean, $violations];
    }

    /** @throws UnsafeNotificationContent */
    public static function assertSafe(array $params, array $allowed): void
    {
        [, $violations] = self::sanitize($params, $allowed);

        if ($violations !== []) {
            throw new UnsafeNotificationContent('Isi notifikasi tidak aman: '.implode('; ', $violations));
        }
    }

    private static function violation(string $key, mixed $value, array $allowed): ?string
    {
        if (! in_array($key, $allowed, true)) {
            return 'parameter tidak ada di template';
        }

        foreach (self::FORBIDDEN_KEYS as $word) {
            if (str_contains(strtolower($key), $word)) {
                return 'kunci terlarang';
            }
        }

        if (! is_scalar($value)) {
            return 'bukan nilai skalar';
        }

        $text = (string) $value;

        if (mb_strlen($text) > 120) {
            return 'terlalu panjang';
        }

        return preg_match(self::SENSITIVE_VALUE, $text) === 1 ? 'memuat nominal atau angka panjang' : null;
    }
}
