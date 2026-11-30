<?php

namespace App\Support\Locale;

use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Teks tanggal untuk tampilan dan pesan, mengikuti locale pengguna. Tanggal (tanpa jam) ditampilkan apa adanya; waktu absolut
 * dikonversi ke zona yang diminta (site) atau zona usaha (WIB) dan diberi label zonanya. Nilai isian `type="date"` tetap ISO.
 */
final class DateText
{
    private const ZONES = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'];

    /** Mis. "2 Nov 2026" / "Nov 2, 2026". null tetap null agar pemanggil dapat memberi pengganti. */
    public static function date(CarbonInterface|string|null $value): ?string
    {
        return $value === null || $value === '' ? null : self::carbon($value)->isoFormat('ll');
    }

    /** Tanggal dan jam dalam $zone (bawaan: zona usaha) beserta labelnya. */
    public static function dateTime(CarbonInterface|string|null $value, ?string $zone = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $zone ??= BusinessDate::zone();
        $local = self::carbon($value)->setTimezone($zone);

        return $local->isoFormat('lll').' '.(self::ZONES[$zone] ?? $local->format('T'));
    }

    /** Seperti dateTime() tetapi sampai mikrodetik, untuk penelusuran audit. */
    public static function precise(CarbonInterface|string|null $value, ?string $zone = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $zone ??= BusinessDate::zone();
        $local = self::carbon($value)->setTimezone($zone);

        return $local->isoFormat('ll').' '.$local->format('H:i:s.u').' '.(self::ZONES[$zone] ?? $local->format('T'));
    }

    /** Hari dan tanggal pendek untuk kepala kolom jadwal, mis. "Sen, 2 Nov". */
    public static function weekday(CarbonInterface|string $value): string
    {
        return self::carbon($value)->isoFormat('ddd, D MMM');
    }

    /** Jam dinding menurut locale ("22.00" / "22:00") dari waktu lokal atau teks "HH:MM". Zona sudah diurus pemanggil. */
    public static function clock(CarbonInterface|string $value): string
    {
        $text = $value instanceof CarbonInterface ? $value->format('H:i') : $value;

        return app()->getLocale() === 'en' ? $text : str_replace(':', '.', $text);
    }

    /** Blok tanggal kartu jadwal: bulan pendek dan angka tanggal. @return array{month: string, day: string} */
    public static function dateBlock(CarbonInterface|string $value): array
    {
        $date = self::carbon($value);

        return ['month' => $date->isoFormat('MMM'), 'day' => $date->isoFormat('D')];
    }

    /** "WIB" / "WITA" / "WIT" untuk zona site. */
    public static function zoneLabel(string $zone): string
    {
        return self::ZONES[$zone] ?? Carbon::now($zone)->format('T');
    }

    /** Untuk nilai riwayat campuran: hanya teks yang persis tanggal ISO yang diformat. */
    public static function value(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? self::date($value) : $value;
    }

    private static function carbon(CarbonInterface|string $value): CarbonInterface
    {
        return ($value instanceof CarbonInterface ? $value->copy() : Carbon::parse($value))->locale(app()->getLocale());
    }
}
