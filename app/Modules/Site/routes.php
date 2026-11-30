<?php

use App\Modules\Site\Http\Controllers\RegionController;
use App\Modules\Site\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

/*
| UI-SITE-01 (portal Management, /sites). Setiap rute dijaga `can:` (default deny) dan MFA; controller dan Action memeriksa ulang izin + scope.
| Site dan wilayah tidak punya rute DELETE: dinonaktifkan lewat status.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('sites')->group(function () {
    Route::get('/', [SiteController::class, 'index'])->middleware('can:SITE.view')->name('site.index');
    Route::get('/regions', [RegionController::class, 'index'])->middleware('can:SITE.view')->name('site.regions');
    Route::get('/{site}', [SiteController::class, 'show'])->whereNumber('site')->middleware('can:SITE.view')->name('site.show');

    Route::middleware('can:SITE.manage')->group(function () {
        Route::post('/', [SiteController::class, 'store'])->name('site.store');
        Route::post('/regions', [RegionController::class, 'store'])->name('site.regions.store');
        Route::post('/regions/{region}', [RegionController::class, 'update'])->whereNumber('region')->name('site.regions.update');
        Route::post('/{site}', [SiteController::class, 'update'])->whereNumber('site')->name('site.update');
        Route::post('/{site}/geofence', [SiteController::class, 'geofence'])->whereNumber('site')->name('site.geofence');
        Route::post('/{site}/activate', [SiteController::class, 'activate'])->whereNumber('site')->name('site.activate');
        Route::post('/{site}/deactivate', [SiteController::class, 'deactivate'])->whereNumber('site')->name('site.deactivate');
    });
});
