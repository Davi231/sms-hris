<?php

use App\Modules\Performance\Http\Controllers\MyReviewController;
use App\Modules\Performance\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

/*
| UI-PER-01 (`/performance` Management; `/employee/performance` Employee). Setiap rute dijaga portal + `can:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Bukti hanya lewat tautan bertanda tangan berumur pendek, tetap dengan izin. Tanpa DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('performance')->group(function () {
    Route::middleware('can:PER.view')->group(function () {
        Route::get('/', [ReviewController::class, 'index'])->name('per.index');
        Route::get('/{review}', [ReviewController::class, 'show'])->whereNumber('review')->name('per.show');
        Route::get('/{review}/evidence/{version}', [ReviewController::class, 'evidence'])->whereNumber(['review', 'version'])->middleware('signed')->name('per.evidence');
    });

    Route::middleware('can:PER.assign')->group(function () {
        Route::get('/create', [ReviewController::class, 'createForm'])->name('per.create');
        Route::post('/create', [ReviewController::class, 'store'])->name('per.store');
        Route::post('/{review}/revise', [ReviewController::class, 'revise'])->whereNumber('review')->name('per.revise');
    });

    Route::post('/{review}/submit', [ReviewController::class, 'submit'])->whereNumber('review')->middleware('can:PER.submit')->name('per.submit');
    Route::post('/{review}/assessment', [ReviewController::class, 'assess'])->whereNumber('review')->middleware(['can:PER.review', 'throttle:30,1'])->name('per.assess');
    Route::post('/{review}/decide', [ReviewController::class, 'decide'])->whereNumber('review')->middleware('can:PER.approve')->name('per.decide');
    Route::post('/{review}/publish', [ReviewController::class, 'publish'])->whereNumber('review')->middleware('can:PER.publish')->name('per.publish');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:PER.view'])->prefix('employee/performance')->group(function () {
    Route::get('/', [MyReviewController::class, 'index'])->name('per.mine');
    Route::get('/{review}', [MyReviewController::class, 'show'])->whereNumber('review')->name('per.mine.show');
});
