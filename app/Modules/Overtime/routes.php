<?php

use App\Modules\Overtime\Http\Controllers\MyOvertimeController;
use App\Modules\Overtime\Http\Controllers\OvertimeController;
use App\Modules\Overtime\Http\Controllers\PayrollExportController;
use Illuminate\Support\Facades\Route;

/*
| UI-OVT-01 (`/overtime` Management; `/employee/overtime` Employee). Setiap rute dijaga portal + `can:` (default deny) dan MFA; controller dan
| Action memeriksa ulang izin + scope. Bukti hanya lewat tautan bertanda tangan berumur pendek, tetap dengan izin. Tidak ada rute DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('overtime')->group(function () {
    Route::middleware('can:OVT.view')->group(function () {
        Route::get('/', [OvertimeController::class, 'index'])->name('ovt.index');
        Route::get('/requests/{overtime}', [OvertimeController::class, 'show'])->whereNumber('overtime')->name('ovt.show');
        Route::get('/requests/{overtime}/evidence', [OvertimeController::class, 'evidence'])->whereNumber('overtime')->middleware('signed')->name('ovt.evidence');
    });

    Route::middleware('can:OVT.review')->group(function () {
        Route::post('/requests/{overtime}/realize', [OvertimeController::class, 'realize'])->whereNumber('overtime')->name('ovt.realize');
        Route::post('/requests/{overtime}/verify', [OvertimeController::class, 'verify'])->whereNumber('overtime')->name('ovt.verify');
        Route::post('/requests/{overtime}/cancel', [OvertimeController::class, 'cancel'])->whereNumber('overtime')->name('ovt.cancel');
    });

    Route::middleware('can:OVT.export')->group(function () {
        Route::get('/export', [PayrollExportController::class, 'index'])->name('ovt.export');
        Route::post('/export', [PayrollExportController::class, 'store'])->name('ovt.export.store');
        Route::get('/export/{batch}', [PayrollExportController::class, 'download'])->whereNumber('batch')->name('ovt.export.download');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee'])->prefix('employee/overtime')->group(function () {
    Route::get('/', [MyOvertimeController::class, 'show'])->middleware('can:OVT.view')->name('ovt.mine');

    Route::middleware('can:OVT.submit')->group(function () {
        Route::post('/', [MyOvertimeController::class, 'store'])->middleware('throttle:20,1')->name('ovt.mine.store');
        Route::get('/requests/{overtime}/edit', [MyOvertimeController::class, 'edit'])->whereNumber('overtime')->name('ovt.mine.edit');
        Route::post('/requests/{overtime}', [MyOvertimeController::class, 'update'])->whereNumber('overtime')->middleware('throttle:20,1')->name('ovt.mine.update');
        Route::get('/requests/{overtime}/realize', [MyOvertimeController::class, 'realizeForm'])->whereNumber('overtime')->name('ovt.mine.realize.form');
        Route::post('/requests/{overtime}/realize', [MyOvertimeController::class, 'realize'])->whereNumber('overtime')->middleware('throttle:20,1')->name('ovt.mine.realize');
        Route::post('/requests/{overtime}/cancel', [MyOvertimeController::class, 'cancel'])->whereNumber('overtime')->name('ovt.mine.cancel');
    });
});
