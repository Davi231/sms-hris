<?php

use App\Modules\Work\Http\Controllers\MyReportController;
use App\Modules\Work\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
| UI-WRK-01 (`/work-reports` Management; `/employee/work-reports` Employee). Setiap rute dijaga portal + `can:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Foto hanya lewat tautan bertanda tangan berumur pendek, tetap dengan izin. Tanpa DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('work-reports')->group(function () {
    Route::get('/export', [ReportController::class, 'export'])->middleware('can:WRK.export')->name('wrk.export');
    Route::post('/{report}/review', [ReportController::class, 'review'])->whereNumber('report')->middleware('can:WRK.review')->name('wrk.review');

    Route::middleware('can:WRK.view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('wrk.index');
        Route::get('/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('wrk.show');
        Route::get('/{report}/photos/{photo}', [ReportController::class, 'photo'])->whereNumber(['report', 'photo'])->middleware('signed')->name('wrk.photo');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee'])->prefix('employee/work-reports')->group(function () {
    Route::middleware('can:WRK.view')->group(function () {
        Route::get('/', [MyReportController::class, 'index'])->name('wrk.mine');
        Route::get('/{report}', [MyReportController::class, 'show'])->whereNumber('report')->name('wrk.mine.show');
        Route::get('/{report}/photos/{photo}', [MyReportController::class, 'photo'])->whereNumber(['report', 'photo'])->middleware('signed')->name('wrk.mine.photo');
    });

    Route::middleware('can:WRK.submit')->group(function () {
        Route::get('/form', [MyReportController::class, 'form'])->name('wrk.mine.form');
        Route::post('/', [MyReportController::class, 'store'])->middleware('throttle:30,1')->name('wrk.mine.store');
        Route::post('/{report}', [MyReportController::class, 'update'])->whereNumber('report')->middleware('throttle:30,1')->name('wrk.mine.update');
    });
});
