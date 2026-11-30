<?php

use App\Modules\Config\Http\Controllers\ConfigController;
use App\Modules\Config\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

/*
| UI-CFG-01 (portal Management, /settings). Setiap rute dijaga `can:` (default deny) dan MFA; Action di baliknya memeriksa ulang.
| Kunci parameter tidak dikenal = 404.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('settings')->group(function () {
    Route::middleware('can.any:CFG.view,CFG.configure,CFG.publish')->group(function () {
        Route::get('/', [ConfigController::class, 'index'])->name('cfg.index');
        Route::get('/parameters/{key}', [ConfigController::class, 'show'])->where('key', '[a-z0-9_.]+')->name('cfg.show');
    });

    Route::middleware('can:CFG.configure')->group(function () {
        Route::post('/parameters/{key}/draft', [ConfigController::class, 'draft'])->where('key', '[a-z0-9_.]+')->name('cfg.draft');
        Route::post('/parameters/{key}/versions/{version}/validate', [ConfigController::class, 'validateVersion'])->where('key', '[a-z0-9_.]+')->name('cfg.validate');
        Route::post('/parameters/{key}/rollback', [ConfigController::class, 'rollback'])->where('key', '[a-z0-9_.]+')->name('cfg.rollback');
        Route::get('/import', [ImportController::class, 'show'])->name('cfg.import');
        Route::post('/import', [ImportController::class, 'preview'])->name('cfg.import.preview');
        Route::post('/import/apply', [ImportController::class, 'apply'])->name('cfg.import.apply');
    });

    Route::middleware('can:CFG.publish')->group(function () {
        Route::post('/parameters/{key}/versions/{version}/publish', [ConfigController::class, 'publish'])->where('key', '[a-z0-9_.]+')->name('cfg.publish');
        Route::post('/parameters/{key}/versions/{version}/return', [ConfigController::class, 'return'])->where('key', '[a-z0-9_.]+')->name('cfg.return');
    });
});
