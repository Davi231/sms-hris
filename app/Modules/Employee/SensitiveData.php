<?php

namespace App\Modules\Employee;

use Illuminate\Support\Facades\Crypt;

/**
 * NIK dan nomor rekening: enkripsi di database (kunci aplikasi), hash buta untuk cek duplikat tanpa membuka isi, dan masking untuk tampilan.
 * PERHATIAN: APP_KEY tidak boleh hilang atau berganti tanpa prosedur rotasi, kalau tidak data terenkripsi tidak terbaca.
 */
class SensitiveData
{
    public function encrypt(string $value): string
    {
        return Crypt::encryptString($value);
    }

    public function decrypt(string $cipher): string
    {
        return Crypt::decryptString($cipher);
    }

    /** Hash tetap (HMAC) dari nilai ternormalisasi; sama untuk NIK yang sama, tidak bisa dibalik tanpa kunci. */
    public function blindIndex(string $value): string
    {
        $key = (string) config('app.key');
        $key = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7)) : $key;

        return hash_hmac('sha256', preg_replace('/\D+/', '', $value) ?? '', $key);
    }

    /** 3173••••••••0004: empat angka awal dan akhir. */
    public function maskNik(string $nik): string
    {
        return strlen($nik) <= 8 ? str_repeat('•', strlen($nik)) : substr($nik, 0, 4).str_repeat('•', strlen($nik) - 8).substr($nik, -4);
    }

    /** ••••••1234: empat angka akhir. */
    public function maskAccount(string $number): string
    {
        $digits = preg_replace('/\s+/', '', $number) ?? '';

        return strlen($digits) <= 4 ? str_repeat('•', strlen($digits)) : str_repeat('•', min(8, strlen($digits) - 4)).substr($digits, -4);
    }
}
