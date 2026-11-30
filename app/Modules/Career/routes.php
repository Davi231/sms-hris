<?php

use App\Modules\Career\Http\Controllers\ApplicantController;
use App\Modules\Career\Http\Controllers\PublicVacancyController;
use Illuminate\Support\Facades\Route;

/*
| UI-CAR-01 (`/careers`). Publik (daftar putih guard test, nama `career.public.*`): hanya lowongan terbuka dan hanya kolom publik.
| Selebihnya milik pelamar sendiri: portal + `can:` + pemeriksaan pemilik. CV hanya lewat tautan bertanda tangan. Tanpa DELETE.
*/

Route::middleware('web')->group(function () {
    Route::get('/careers', [PublicVacancyController::class, 'index'])->name('career.public.jobs');
    Route::get('/careers/{vacancy}', [PublicVacancyController::class, 'show'])->whereNumber('vacancy')->name('career.public.show');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.career'])->group(function () {
    Route::middleware('can:CAR.apply')->group(function () {
        Route::get('/career/profile', [ApplicantController::class, 'profile'])->name('car.profile');
        Route::post('/career/profile', [ApplicantController::class, 'saveProfile'])->middleware('throttle:20,1')->name('car.profile.save');
        Route::get('/careers/{vacancy}/apply', [ApplicantController::class, 'applyForm'])->whereNumber('vacancy')->name('car.apply');
        Route::post('/careers/{vacancy}/apply', [ApplicantController::class, 'apply'])->whereNumber('vacancy')->middleware('throttle:10,1')->name('car.apply.store');
        Route::post('/career/applications/{application}/withdraw', [ApplicantController::class, 'withdraw'])->whereNumber('application')->name('car.applications.withdraw');
        Route::post('/career/offers/{offer}/respond', [ApplicantController::class, 'respond'])->whereNumber('offer')->name('car.offer.respond');
    });

    Route::middleware('can:CAR.track')->group(function () {
        Route::get('/career/applications', [ApplicantController::class, 'index'])->name('car.applications');
        Route::get('/career/applications/{application}', [ApplicantController::class, 'show'])->whereNumber('application')->name('car.applications.show');
    });

    Route::get('/career/applications/{application}/cv', [ApplicantController::class, 'cv'])->whereNumber('application')->middleware(['can:CAR.view', 'signed'])->name('car.cv');
});
