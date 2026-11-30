<?php

use App\Modules\Project\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

/*
| UI-PRO-01 (portal Management, /projects). Setiap rute dijaga `can:` (default deny) dan MFA; Action di baliknya memeriksa ulang izin + scope.
| Proyek tidak punya rute DELETE: ditutup lewat status; melepas site hanya menonaktifkan tautan.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('projects')->group(function () {
    Route::get('/', [ProjectController::class, 'index'])->middleware('can:PRO.view')->name('pro.index');
    Route::get('/{project}', [ProjectController::class, 'show'])->middleware('can:PRO.view')->name('pro.show');

    Route::middleware('can:PRO.manage')->group(function () {
        Route::post('/', [ProjectController::class, 'store'])->name('pro.store');
        Route::post('/{project}', [ProjectController::class, 'update'])->name('pro.update');
        Route::post('/{project}/submit', [ProjectController::class, 'submit'])->name('pro.submit');
        Route::post('/{project}/closing', [ProjectController::class, 'startClosing'])->name('pro.closing');
        Route::post('/{project}/close', [ProjectController::class, 'close'])->name('pro.close');
        Route::post('/{project}/sites', [ProjectController::class, 'linkSite'])->name('pro.sites.link');
        Route::post('/{project}/sites/{site}/unlink', [ProjectController::class, 'unlinkSite'])->whereNumber('site')->name('pro.sites.unlink');
        Route::post('/{project}/quotas', [ProjectController::class, 'saveQuota'])->name('pro.quotas.store');
        Route::post('/{project}/quotas/{quota}/submit', [ProjectController::class, 'submitQuota'])->name('pro.quotas.submit');
    });
});
