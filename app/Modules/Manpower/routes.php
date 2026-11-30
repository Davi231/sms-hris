<?php

use App\Modules\Manpower\Http\Controllers\ManpowerController;
use Illuminate\Support\Facades\Route;

/*
| UI-MAN-01 (portal Management, /manpower). Setiap rute dijaga `can:`/`can.any:` (default deny) dan MFA; controller dan Action memeriksa ulang izin + scope.
| Permintaan tidak punya rute DELETE: dibatalkan atau ditutup lewat status; tautan dilepas tanpa menghapus. Approval lewat menu Persetujuan.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('manpower')->group(function () {
    Route::get('/', [ManpowerController::class, 'index'])->middleware('can:MAN.view')->name('man.index');
    Route::get('/{manpower}', [ManpowerController::class, 'show'])->whereNumber('manpower')->middleware('can:MAN.view')->name('man.show');
    Route::post('/{manpower}/close', [ManpowerController::class, 'close'])->whereNumber('manpower')->middleware('can:MAN.manage')->name('man.close');

    Route::middleware('can.any:MAN.manage,MAN.submit')->group(function () {
        Route::get('/create', [ManpowerController::class, 'create'])->name('man.create');
        Route::post('/', [ManpowerController::class, 'store'])->name('man.store');
        Route::post('/{manpower}', [ManpowerController::class, 'update'])->whereNumber('manpower')->name('man.update');
        Route::post('/{manpower}/submit', [ManpowerController::class, 'submit'])->whereNumber('manpower')->name('man.submit');
        Route::post('/{manpower}/cancel', [ManpowerController::class, 'cancel'])->whereNumber('manpower')->name('man.cancel');
        Route::post('/{manpower}/link', [ManpowerController::class, 'link'])->whereNumber('manpower')->name('man.link');
        Route::post('/{manpower}/fills/{fill}/unlink', [ManpowerController::class, 'unlink'])->whereNumber(['manpower', 'fill'])->name('man.unlink');
        Route::post('/{manpower}/replacements', [ManpowerController::class, 'replace'])->whereNumber('manpower')->name('man.replace');
    });
});
