<?php

namespace App\Modules\Attendance;

use Illuminate\Support\Carbon;

/** Jam dinding "HH:MM" pada tanggal kerja menjadi waktu absolut (UTC) menurut zona site. Shift lintas tengah malam jatuh ke hari berikutnya. */
final class LocalTime
{
    public static function valid(mixed $time): bool
    {
        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    /** $notBefore: bila hasilnya lebih dari 12 jam sebelum acuan ini (mis. awal shift malam), yang dimaksud adalah hari berikutnya. */
    public static function on(string $date, string $time, string $timezone, ?Carbon $notBefore = null): Carbon
    {
        $at = Carbon::createFromFormat('!Y-m-d H:i', $date.' '.$time, $timezone)->utc();

        return $notBefore !== null && $at->lt($notBefore->copy()->subHours(12)) ? $at->addDay() : $at;
    }

    /** Jam keluar sesudah acuan (jam masuk atau awal shift). */
    public static function after(string $date, string $time, string $timezone, Carbon $reference): Carbon
    {
        $at = self::on($date, $time, $timezone);

        while ($at->lte($reference)) {
            $at->addDay();
        }

        return $at;
    }
}
