<?php

use App\Modules\Asset\Http\Controllers\AssetController;
use App\Modules\Asset\Http\Controllers\MyAssetController;
use Illuminate\Support\Facades\Route;

/* UI-AST-01 (`/assets` Management; `/employee/assets` Employee). Portal + `can:`; scope site diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('assets')->group(function () {
    Route::middleware('can:AST.view')->group(function () {
        Route::get('/', [AssetController::class, 'index'])->name('ast.index');
        Route::get('/recap', [AssetController::class, 'recap'])->name('ast.recap');
        Route::get('/{asset}', [AssetController::class, 'show'])->whereNumber('asset')->name('ast.show');
        Route::get('/{asset}/handovers/{handover}/incident', [AssetController::class, 'incident'])->whereNumber(['asset', 'handover'])->name('ast.incident');
    });
    Route::middleware('can:AST.manage')->group(function () {
        Route::post('/', [AssetController::class, 'store'])->name('ast.store');
        Route::post('/{asset}', [AssetController::class, 'update'])->whereNumber('asset')->name('ast.update');
        Route::post('/{asset}/stock', [AssetController::class, 'stock'])->whereNumber('asset')->name('ast.stock');
        Route::post('/{asset}/handover', [AssetController::class, 'handover'])->whereNumber('asset')->name('ast.handover');
        Route::post('/{asset}/handovers/{handover}/return', [AssetController::class, 'giveBack'])->whereNumber(['asset', 'handover'])->name('ast.return');
        Route::post('/{asset}/{step}', [AssetController::class, 'step'])->whereNumber('asset')->whereIn('step', ['repaired', 'retire'])->name('ast.step');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:AST.view'])->get('/employee/assets', MyAssetController::class)->name('ast.mine');
