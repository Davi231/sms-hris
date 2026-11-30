<?php

use App\Modules\Auth\Http\Controllers\LoginController;
use App\Modules\Auth\Http\Controllers\MfaController;
use App\Modules\Auth\Http\Controllers\PasswordHelpController;
use App\Modules\Auth\Http\Controllers\PortalController;
use App\Modules\Auth\Http\Controllers\ProfileController;
use App\Modules\Auth\Http\Controllers\RegisterController;
use Illuminate\Support\Facades\Route;

/*
| Rute AUTH (login sederhana; lihat CLAUDE.md "Keputusan pengguna yang menyimpang dari PRD").
| Tidak ada aktivasi/reset lewat token dan tidak ada verifikasi email. Rute auth masuk daftar putih guard test;
| halaman portal dilindungi `can:PORTAL.*`. Tidak ada rute DELETE.
*/

Route::middleware('web')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->name('login.store');

        // Hanya petunjuk menghubungi admin/HR (tanpa formulir, tanpa email).
        Route::get('/forgot-password', PasswordHelpController::class)->name('password.request');

        Route::get('/register', [RegisterController::class, 'create'])->name('register');
        Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
    });

    // MFA admin (di belakang parameter auth.admin_mfa_required): menunggu langkah kedua atau sudah login tetapi belum terverifikasi.
    Route::get('/mfa/challenge', [MfaController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/mfa/verify', [MfaController::class, 'verify'])->middleware('throttle:20,1')->name('mfa.verify');
    Route::get('/mfa/setup', [MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/mfa/confirm', [MfaController::class, 'confirm'])->middleware('throttle:20,1')->name('mfa.confirm');
    Route::get('/mfa/recovery', [MfaController::class, 'recovery'])->middleware('auth')->name('mfa.recovery');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/no-access', [LoginController::class, 'noAccess'])->name('login.no-access');

        // Profil sendiri (ganti password). Boleh dibuka saat wajib-ganti password.
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');

        Route::middleware(['mfa', 'can:PORTAL.management'])->get('/management', [PortalController::class, 'management'])->name('management.home');
        Route::middleware(['mfa', 'can:PORTAL.employee'])->get('/employee', [PortalController::class, 'employee'])->name('employee.home');
        Route::middleware(['mfa', 'can:PORTAL.career'])->get('/career/account', [PortalController::class, 'career'])->name('career.account');
    });
});
