<?php

namespace App\Support\Export;

/** Baca dan tulis CSV bersama: pemisah koma atau titik koma (Excel berlokal Indonesia), dan pencegahan injeksi rumus spreadsheet. */
final class Csv
{
    public const MAX_BYTES = 1048576;

    public const MAX_ROWS = 2000;

    /** Mencegah sel dibaca sebagai rumus saat dibuka di spreadsheet. */
    public static function cell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * Baris pertama = nama kolom. Mengembalikan baris data berkunci nama kolom, atau kunci galat: too_large | header | empty | too_many.
     *
     * @param  list<string>  $required
     * @return list<array<string, string>>|string
     */
    public static function rows(string $content, array $required): array|string
    {
        if (strlen($content) > self::MAX_BYTES) {
            return 'too_large';
        }

        $lines = preg_split('/\r\n|\n|\r/', trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $content)));
        $first = (string) array_shift($lines);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv($first, $separator, '"', ''));

        if (array_diff($required, $header) !== []) {
            return 'header';
        }

        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $values = str_getcsv($line, $separator, '"', '');
                $rows[] = array_map(fn ($v) => trim((string) $v), array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), '')));
            }
        }

        return $rows === [] ? 'empty' : (count($rows) > self::MAX_ROWS ? 'too_many' : $rows);
    }
}
