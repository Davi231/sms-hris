<?php

namespace App\Modules\Kpi;

use App\Modules\Config\Parameters;
use Carbon\CarbonInterface;
use Illuminate\Support\Number;

/** Tampilan angka KPI mengikuti locale. Perhitungan tidak dibulatkan oleh tampilan. */
final class KpiText
{
    /** Target dan aktual: sampai 4 desimal, tanpa nol di belakang. */
    public static function value(?float $value): string
    {
        return $value === null ? __('kpi::kpi.ui.not_available') : (string) Number::format($value, maxPrecision: 4);
    }

    /** Skor dan total: jumlah desimal tampilan (parameter, TODO-DEC-03). Belum lengkap bukan nol. */
    public static function score(?float $score): string
    {
        return $score === null ? __('kpi::kpi.ui.incomplete') : (string) Number::format($score, precision: (int) app(Parameters::class)->get('kpi.display_decimals'));
    }

    /** Bulan penilaian menurut locale, mis. "November 2026". */
    public static function period(CarbonInterface $start): string
    {
        return $start->isoFormat('MMMM YYYY');
    }
}
