<?php

use App\Modules\Training\Http\Controllers\MyTrainingController;
use App\Modules\Training\Http\Controllers\TrainingController;
use Illuminate\Support\Facades\Route;

/* UI-TRN-01 (`/training` Management; `/employee/training` Employee). Portal + `can:`; scope peserta diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('training')->group(function () {
    Route::middleware('can:TRN.view')->group(function () {
        Route::get('/', [TrainingController::class, 'index'])->name('trn.index');
        Route::get('/sessions/{session}', [TrainingController::class, 'show'])->whereNumber('session')->name('trn.show');
        Route::get('/certificates', [TrainingController::class, 'certificates'])->name('trn.certificates');
        Route::get('/readiness', [TrainingController::class, 'readiness'])->name('trn.readiness');
    });
    Route::get('/certificates/{certificate}/download', [TrainingController::class, 'download'])->whereNumber('certificate')->middleware('can:TRN.download')->name('trn.download');
    Route::middleware('can:TRN.manage')->group(function () {
        Route::get('/courses', [TrainingController::class, 'courses'])->name('trn.courses');
        Route::post('/courses', [TrainingController::class, 'storeCourse'])->name('trn.courses.store');
        Route::post('/courses/{course}', [TrainingController::class, 'updateCourse'])->whereNumber('course')->name('trn.courses.update');
        Route::post('/sessions', [TrainingController::class, 'storeSession'])->name('trn.sessions.store');
        Route::post('/sessions/{session}/participants', [TrainingController::class, 'assign'])->whereNumber('session')->name('trn.assign');
        Route::post('/sessions/{session}/participants/{participant}', [TrainingController::class, 'result'])->whereNumber(['session', 'participant'])->name('trn.result');
        Route::post('/certificates', [TrainingController::class, 'storeCertificate'])->name('trn.certificates.store');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:TRN.view'])->prefix('employee/training')->group(function () {
    Route::get('/', [MyTrainingController::class, 'index'])->name('trn.mine');
    Route::get('/certificates/{certificate}', [MyTrainingController::class, 'download'])->whereNumber('certificate')->name('trn.mine.download');
});
