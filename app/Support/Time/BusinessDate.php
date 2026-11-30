<?php

namespace App\Support\Time;

use Illuminate\Support\Carbon;

/**
 * "Hari ini" untuk data tingkat perusahaan (tanggal efektif, periode proyek, hak akses, parameter): tanggal di zona usaha,
 * WIB (Asia/Jakarta). Waktu absolut tetap disimpan dalam zona aplikasi (UTC). Data milik site memakai zona site (`Site::today()`).
 * TODO-DEC-02: zona usaha (keputusan pemilik proyek 2026-11-26; konfirmasi ke client). Disimpan di config, bukan parameter CFG,
 * karena versi parameter sendiri dipilih berdasarkan tanggal ini.
 */
final class BusinessDate
{
    public static function zone(): string
    {
        return (string) config('hris.business_timezone', 'Asia/Jakarta');
    }

    /** Tanggal kalender hari ini (Y-m-d). */
    public static function today(): string
    {
        return now(self::zone())->toDateString();
    }

    /** Hari ini sebagai Carbon pukul 00:00 di zona aplikasi, sebanding dengan kolom bertipe `date`. */
    public static function now(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', self::today());
    }
}
