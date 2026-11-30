<?php

use App\Modules\Shift\Http\Controllers\BulkController;
use App\Modules\Shift\Http\Controllers\ImportController;
use App\Modules\Shift\Http\Controllers\MasterController;
use App\Modules\Shift\Http\Controllers\MyScheduleController;
use App\Modules\Shift\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

/*
| UI-SHF-01 (`/schedules` Management; `/employee/schedules` Employee). Setiap rute dijaga portal + `can:`/`can.any:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Tidak ada rute DELETE: draf dibuang, jadwal terbit digantikan versi baru, master dinonaktifkan.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('schedules')->group(function () {
    Route::middleware('can:SHF.view')->group(function () {
        Route::get('/', [ScheduleController::class, 'index'])->name('shf.index');
        Route::get('/entry', [ScheduleController::class, 'entry'])->name('shf.entry');
        Route::get('/corrections/{correction}', [ScheduleController::class, 'correction'])->whereNumber('correction')->name('shf.corrections.show');
        Route::get('/templates', [MasterController::class, 'templates'])->name('shf.templates');
        Route::get('/patterns', [MasterController::class, 'patterns'])->name('shf.patterns');
    });

    Route::get('/publish', [ScheduleController::class, 'publishForm'])->middleware('can.any:SHF.publish,SHF.manage,SHF.edit,SHF.correct')->name('shf.publish');
    Route::post('/publish', [ScheduleController::class, 'publish'])->middleware('can:SHF.publish')->name('shf.publish.apply');

    Route::middleware('can.any:SHF.manage,SHF.edit,SHF.correct')->group(function () {
        Route::post('/entry', [ScheduleController::class, 'save'])->name('shf.entry.save');
        Route::post('/entry/{entry}/discard', [ScheduleController::class, 'discard'])->whereNumber('entry')->name('shf.entry.discard');
        Route::post('/corrections', [ScheduleController::class, 'submitCorrection'])->name('shf.corrections.submit');
        Route::get('/bulk', [BulkController::class, 'form'])->name('shf.bulk');
        Route::post('/bulk', [BulkController::class, 'apply'])->name('shf.bulk.apply');
    });

    Route::middleware('can.any:SHF.configure,SHF.manage')->group(function () {
        Route::post('/templates', [MasterController::class, 'storeTemplate'])->name('shf.templates.store');
        Route::post('/templates/{template}', [MasterController::class, 'updateTemplate'])->whereNumber('template')->name('shf.templates.update');
        Route::post('/templates/{template}/deactivate', [MasterController::class, 'deactivateTemplate'])->whereNumber('template')->name('shf.templates.deactivate');
        Route::post('/patterns', [MasterController::class, 'storePattern'])->name('shf.patterns.store');
        Route::post('/patterns/{pattern}', [MasterController::class, 'updatePattern'])->whereNumber('pattern')->name('shf.patterns.update');
        Route::post('/patterns/{pattern}/deactivate', [MasterController::class, 'deactivatePattern'])->whereNumber('pattern')->name('shf.patterns.deactivate');
        Route::post('/exceptions', [MasterController::class, 'storeException'])->name('shf.exceptions.store');
        Route::post('/exceptions/{exception}', [MasterController::class, 'updateException'])->whereNumber('exception')->name('shf.exceptions.update');
        Route::post('/exceptions/{exception}/deactivate', [MasterController::class, 'deactivateException'])->whereNumber('exception')->name('shf.exceptions.deactivate');
    });

    Route::middleware('can.any:SHF.import,SHF.manage')->group(function () {
        Route::get('/import', [ImportController::class, 'show'])->name('shf.import');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('shf.import.preview');
        Route::post('/import', [ImportController::class, 'apply'])->name('shf.import.apply');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:SHF.view'])->get('/employee/schedules', [MyScheduleController::class, 'show'])->name('shf.mine');
