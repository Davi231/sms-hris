<?php

use App\Modules\Organization\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
| UI-ORG-01 (portal Management, /people/organization). Setiap rute dijaga `can:` (default deny) dan MFA; Action di baliknya memeriksa ulang
| izin + scope. Unit/jabatan tidak punya rute DELETE: dinonaktifkan lewat versi bertanggal efektif.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('people/organization')->group(function () {
    Route::middleware('can:ORG.view')->group(function () {
        Route::get('/', [OrganizationController::class, 'index'])->name('org.index');
        Route::get('/units/{unit}', [OrganizationController::class, 'showUnit'])->name('org.units.show');
        Route::get('/positions/{position}', [OrganizationController::class, 'showPosition'])->name('org.positions.show');
    });

    Route::post('/units', [OrganizationController::class, 'storeUnit'])->middleware('can:ORG.create')->name('org.units.store');
    Route::post('/units/{unit}/versions', [OrganizationController::class, 'updateUnit'])->middleware('can:ORG.update')->name('org.units.update');
    Route::post('/positions', [OrganizationController::class, 'storePosition'])->middleware('can:ORG.create')->name('org.positions.store');
    Route::post('/positions/{position}/versions', [OrganizationController::class, 'updatePosition'])->middleware('can:ORG.update')->name('org.positions.update');
    Route::post('/supervisors', [OrganizationController::class, 'storeSupervisor'])->middleware('can:ORG.update')->name('org.supervisors.store');
    Route::post('/changes/{type}/{change}/submit', [OrganizationController::class, 'submit'])->middleware('can:ORG.submit')->where('type', 'unit|position|supervisor')->name('org.submit');
});
