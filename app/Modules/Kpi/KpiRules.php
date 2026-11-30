<?php

namespace App\Modules\Kpi;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Isian bersama aksi KPI. */
final class KpiRules
{
    private const MAX_VALUE = 1_000_000_000_000;

    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('kpi::kpi.errors.'.$key, $replace)]);
    }

    public static function text(mixed $value, string $field, int $max = 500): string
    {
        $text = trim((string) (is_scalar($value) ? $value : ''));

        if ($text === '') {
            self::fail($field, 'required');
        }

        return mb_substr($text, 0, $max);
    }

    /** Angka nol atau lebih, paling banyak 4 desimal; koma diterima sebagai pemisah desimal. */
    public static function number(mixed $value, string $field, float $max = self::MAX_VALUE): float
    {
        $text = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

        if (! preg_match('/^\d{1,13}(\.\d{1,4})?$/', $text) || (float) $text > $max) {
            self::fail($field, 'number');
        }

        return (float) $text;
    }

    /** Bulan penilaian `YYYY-MM` (periode bulan kalender, TODO-DEC-03). @return array{period: string, start: string, end: string} */
    public static function period(mixed $value): array
    {
        $period = is_string($value) ? trim($value) : '';

        if (! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period)) {
            self::fail('period', 'period');
        }

        $start = Carbon::createFromFormat('!Y-m', $period);

        return ['period' => $period, 'start' => $start->toDateString(), 'end' => $start->copy()->endOfMonth()->toDateString()];
    }
}
