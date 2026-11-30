<?php

namespace App\Modules\Kpi;

/**
 * Rumus KPI versi `kpi-1` (PRD H.1, contoh; TODO-DEC-03). Fungsi murni: masukan yang sama selalu menghasilkan keluaran yang sama (KPI-004).
 * Ubah rumus = versi baru; hasil lama menyimpan versi yang dipakai.
 */
final class KpiMath
{
    public const VERSION = 'kpi-1';

    /**
     * Skor indikator "makin tinggi makin baik" = aktual / target x 100. Rumus "makin rendah makin baik" belum ditetapkan, jadi belum lengkap
     * sampai diubah manual. Data yang tidak ada tidak dihitung nol.
     *
     * @return array{score: ?float, reason: ?string}
     */
    public static function score(string $direction, ?float $actual, ?float $target, float $cap = 0): array
    {
        $reason = match (true) {
            $target === null => 'no_target',
            $actual === null => 'no_data',
            $target == 0.0 => 'target_zero',
            $direction !== 'higher' => 'no_formula',
            $actual < 0 || $target < 0 => 'negative',
            default => null,
        };

        if ($reason !== null) {
            return ['score' => null, 'reason' => $reason];
        }

        $score = $actual / $target * 100;

        return ['score' => round($cap > 0 ? min($score, $cap) : $score, 4), 'reason' => null];
    }

    /**
     * Total = jumlah(bobot x skor) / 100. Satu indikator belum lengkap = total tidak ada (bukan nol, bobot tidak dibagi ulang).
     *
     * @param  list<array{weight: float|int, score: float|int|null}>  $lines
     */
    public static function total(array $lines): ?float
    {
        if ($lines === [] || array_filter($lines, fn (array $line) => $line['score'] === null) !== []) {
            return null;
        }

        return round(array_sum(array_map(fn (array $line) => $line['weight'] * $line['score'], $lines)) / 100, 4);
    }
}
