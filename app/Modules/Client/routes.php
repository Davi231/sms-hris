<?php

use App\Modules\Client\Http\Controllers\ClientController;
use Illuminate\Support\Facades\Route;

/*
| UI-CLI-01 (portal Management, /clients). Setiap rute dijaga `can:` (default deny) dan MFA; Action di baliknya memeriksa ulang izin + scope.
| Klien tidak punya rute DELETE: dinonaktifkan lewat status (histori tetap).
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('clients')->group(function () {
    Route::get('/', [ClientController::class, 'index'])->middleware('can:CLI.view')->name('cli.index');
    Route::post('/', [ClientController::class, 'store'])->middleware('can:CLI.manage')->name('cli.store');
    Route::get('/{client}', [ClientController::class, 'show'])->middleware('can:CLI.view')->name('cli.show');
    Route::middleware('can:CLI.manage')->group(function () {
        Route::post('/{client}', [ClientController::class, 'update'])->name('cli.update');
        Route::post('/{client}/contacts', [ClientController::class, 'saveContact'])->name('cli.contacts.store');
        Route::post('/{client}/contacts/{contact}', [ClientController::class, 'saveContact'])->name('cli.contacts.update');
        Route::post('/{client}/activate', [ClientController::class, 'activate'])->name('cli.activate');
        Route::post('/{client}/deactivate', [ClientController::class, 'deactivate'])->name('cli.deactivate');
        Route::post('/{client}/override', [ClientController::class, 'override'])->name('cli.override');
    });
});
