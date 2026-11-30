<?php

use App\Modules\Leave\Http\Controllers\LeaveController;
use App\Modules\Leave\Http\Controllers\MyLeaveController;
use App\Modules\Leave\Http\Controllers\PolicyController;
use Illuminate\Support\Facades\Route;

/*
| UI-LEV-01 (`/leave` Management; `/employee/leave` Employee). Setiap rute dijaga portal + `can:`/`can.any:` (default deny) dan MFA; controller dan
| Action memeriksa ulang izin + scope. Lampiran hanya lewat tautan bertanda tangan berumur pendek, tetap dengan izin. Tidak ada rute DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('leave')->group(function () {
    Route::middleware('can:LEV.view')->group(function () {
        Route::get('/', [LeaveController::class, 'index'])->name('lev.index');
        Route::get('/requests/{leave}', [LeaveController::class, 'show'])->whereNumber('leave')->name('lev.show');
        Route::get('/requests/{leave}/attachment', [LeaveController::class, 'attachment'])->whereNumber('leave')->middleware('signed')->name('lev.attachment');
        Route::get('/calendar', [LeaveController::class, 'calendar'])->name('lev.calendar');
        Route::get('/recap', [LeaveController::class, 'recap'])->name('lev.recap');
        Route::get('/balances', [PolicyController::class, 'balances'])->name('lev.balances');
        Route::get('/types', [PolicyController::class, 'types'])->name('lev.types');
    });

    Route::get('/create', [LeaveController::class, 'create'])->middleware('can:LEV.create')->name('lev.create');
    Route::post('/requests', [LeaveController::class, 'store'])->middleware('can:LEV.create')->name('lev.store');
    Route::post('/requests/{leave}/cancel', [LeaveController::class, 'cancel'])->whereNumber('leave')->middleware('can.any:LEV.review,LEV.create')->name('lev.cancel');

    Route::middleware('can:LEV.update')->group(function () {
        Route::post('/balances', [PolicyController::class, 'grant'])->name('lev.balances.grant');
        Route::post('/balances/{balance}/adjust', [PolicyController::class, 'adjust'])->whereNumber('balance')->name('lev.balances.adjust');
        Route::post('/types/{type}', [PolicyController::class, 'updateType'])->whereNumber('type')->name('lev.types.update');
        Route::post('/types/{type}/deactivate', [PolicyController::class, 'deactivateType'])->whereNumber('type')->name('lev.types.deactivate');
    });
    Route::post('/types', [PolicyController::class, 'storeType'])->middleware('can:LEV.create')->name('lev.types.store');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee'])->prefix('employee/leave')->group(function () {
    Route::get('/', [MyLeaveController::class, 'show'])->middleware('can:LEV.view')->name('lev.mine');

    Route::middleware('can:LEV.submit')->group(function () {
        Route::post('/', [MyLeaveController::class, 'store'])->middleware('throttle:20,1')->name('lev.mine.store');
        Route::get('/requests/{leave}/edit', [MyLeaveController::class, 'edit'])->whereNumber('leave')->name('lev.mine.edit');
        Route::post('/requests/{leave}', [MyLeaveController::class, 'update'])->whereNumber('leave')->middleware('throttle:20,1')->name('lev.mine.update');
        Route::post('/requests/{leave}/cancel', [MyLeaveController::class, 'cancel'])->whereNumber('leave')->name('lev.mine.cancel');
    });
});
