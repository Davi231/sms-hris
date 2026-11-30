<?php

use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Http\Controllers\CorrectionController;
use App\Modules\Attendance\Http\Controllers\FileController;
use App\Modules\Attendance\Http\Controllers\ImportController;
use App\Modules\Attendance\Http\Controllers\MyAttendanceController;
use App\Modules\Attendance\Http\Controllers\PolicyController;
use Illuminate\Support\Facades\Route;

/*
| UI-ATT-01 (`/attendance` Management; `/employee/attendance` Employee). Setiap rute dijaga portal + `can:`/`can.any:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Foto dan bukti hanya lewat tautan bertanda tangan berumur pendek, tetap dengan izin.
| Tidak ada rute DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('attendance')->group(function () {
    Route::middleware('can:ATT.view')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('att.index');
        Route::get('/records/{record}', [AttendanceController::class, 'show'])->whereNumber('record')->name('att.show');
        Route::get('/recap', [AttendanceController::class, 'recap'])->name('att.recap');
        Route::get('/policies', [PolicyController::class, 'index'])->name('att.policies');
        Route::get('/photos/{event}', [FileController::class, 'photo'])->whereNumber('event')->middleware('signed')->name('att.photo');
    });

    Route::post('/review', [AttendanceController::class, 'review'])->middleware('can:ATT.review')->name('att.review');
    Route::get('/export', [AttendanceController::class, 'export'])->middleware('can:ATT.export')->name('att.export');
    Route::post('/policies', [PolicyController::class, 'store'])->middleware('can.any:ATT.configure,ATT.manage')->name('att.policies.store');

    Route::get('/corrections', [CorrectionController::class, 'index'])->middleware('can.any:ATT.view,ATT.review,ATT.correct,ATT.manage')->name('att.corrections');
    Route::middleware('can.any:ATT.correct,ATT.manage')->group(function () {
        Route::get('/corrections/create', [CorrectionController::class, 'create'])->name('att.corrections.create');
        Route::post('/corrections', [CorrectionController::class, 'store'])->name('att.corrections.store');
    });
    Route::middleware('can.any:ATT.view,ATT.review')->group(function () {
        Route::get('/corrections/{correction}', [CorrectionController::class, 'show'])->whereNumber('correction')->name('att.corrections.show');
        Route::get('/corrections/{correction}/evidence', [FileController::class, 'evidence'])->whereNumber('correction')->middleware('signed')->name('att.corrections.evidence');
    });

    Route::middleware('can.any:ATT.import,ATT.manage')->group(function () {
        Route::get('/import', [ImportController::class, 'show'])->name('att.import');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('att.import.preview');
        Route::post('/import', [ImportController::class, 'apply'])->name('att.import.apply');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee'])->prefix('employee/attendance')->group(function () {
    Route::get('/', [MyAttendanceController::class, 'show'])->middleware('can:ATT.view')->name('att.mine');

    Route::middleware('can:ATT.submit')->group(function () {
        Route::post('/clock', [MyAttendanceController::class, 'clock'])->middleware('throttle:20,1')->name('att.clock');
        Route::get('/correction', [MyAttendanceController::class, 'correction'])->name('att.mine.correction');
        Route::post('/correction', [MyAttendanceController::class, 'storeCorrection'])->middleware('throttle:20,1')->name('att.mine.correction.store');
    });
});
