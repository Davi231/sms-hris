<?php

use App\Modules\Tax\Http\Controllers\TaxController;
use Illuminate\Support\Facades\Route;

/* UI-TAX-01 (`/tax`; `/employee/tax`). Portal + `can:`; scope diperiksa di controller/Action. Ekspor punya izin terpisah. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('tax')->group(function () {
    Route::get('/', [TaxController::class, 'index'])->middleware('can:TAX.view')->name('tax.index');
    Route::get('/export', [TaxController::class, 'export'])->middleware('can:TAX.export')->name('tax.export');
    Route::middleware('can:TAX.calculate')->group(function () {
        Route::post('/profiles', [TaxController::class, 'profile'])->name('tax.profiles');
        Route::post('/rules', [TaxController::class, 'rule'])->name('tax.rules');
        Route::post('/results/{result}', [TaxController::class, 'amount'])->whereNumber('result')->name('tax.amount');
    });
    Route::post('/rules/{rule}/activate', [TaxController::class, 'activate'])->whereNumber('rule')->middleware('can:TAX.review')->name('tax.rules.activate');
    Route::post('/review', [TaxController::class, 'review'])->middleware('can:TAX.review')->name('tax.review');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:TAX.view'])->get('/employee/tax', [TaxController::class, 'mine'])->name('tax.mine');
