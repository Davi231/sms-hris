<?php

return [

    // Zona usaha untuk "hari ini" data tingkat perusahaan (App\Support\Time\BusinessDate). TODO-DEC-02: dikonfirmasi ke client.
    'business_timezone' => env('HRIS_BUSINESS_TIMEZONE', 'Asia/Jakarta'),

    /*
    |--------------------------------------------------------------------------
    | Locale (i18n)
    |--------------------------------------------------------------------------
    |
    | Bahasa yang didukung aplikasi. Default dan fallback ada di config/app.php
    | (id). Urutan penentuan locale: users.locale -> session/cookie -> default.
    |
    */

    'locales' => ['id', 'en'],

    'locale_cookie' => 'locale',

    // Umur cookie pilihan bahasa untuk tamu dan halaman Career (menit).
    'locale_cookie_minutes' => 60 * 24 * 365,

    /*
    | Pengalih bahasa per layout. Management aktif; Employee dan Career sudah
    | disiapkan dan cukup diubah menjadi true bila terjemahan en-nya siap.
    */
    'locale_switcher' => [
        'client' => true,
        'management' => true,
        'employee' => false,
        'career' => false,
        'guest' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun admin awal (database/seeders/AdminUserSeeder.php)
    |--------------------------------------------------------------------------
    |
    | Password tidak punya nilai bawaan dan tidak ditulis di repo. Kosong di
    | lokal = dibuat acak dan ditampilkan sekali; di production wajib diisi.
    |
    */
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'Super Admin'),
        'email' => env('SEED_ADMIN_EMAIL', 'admin@sms-hris.test'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    // Data demo (DemoDataSeeder, DevAccountSeeder). Semuanya opsional: di server, tanpa password (atau lebih pendek
    // dari 12 karakter) dipakai password acak yang ditampilkan saat akun dibuat.
    'demo' => [
        'password' => env('DEMO_PASSWORD'),
        'latitude' => env('DEMO_LAT'),
        'longitude' => env('DEMO_LNG'),
        'radius' => env('DEMO_RADIUS'),
    ],

];
