<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use Illuminate\Support\Facades\Route;

/* UI-BIL-01 (`/billing`, Management). Izin lihat, kelola, reviu, setujui, dan ekspor terpisah; scope proyek diperiksa di server. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('billing')->group(function () {
    Route::middleware('can:BIL.view')->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('bil.index');
        Route::get('/rates', [BillingController::class, 'rates'])->name('bil.rates');
        Route::get('/{invoice}', [BillingController::class, 'show'])->whereNumber('invoice')->name('bil.show');
    });
    Route::get('/{invoice}/export/{format}', [BillingController::class, 'export'])->whereNumber('invoice')->whereIn('format', ['pdf', 'csv'])->middleware('can:BIL.export')->name('bil.export');
    Route::middleware('can:BIL.manage')->group(function () {
        Route::post('/rates', [BillingController::class, 'storeRate'])->name('bil.rates.store');
        Route::post('/', [BillingController::class, 'store'])->name('bil.store');
        Route::post('/{invoice}/lines/{action}', [BillingController::class, 'edit'])->whereNumber('invoice')->whereIn('action', ['calculate', 'add', 'remove', 'confirm'])->name('bil.edit');
    });
    Route::post('/{invoice}/decide', [BillingController::class, 'decide'])->whereNumber('invoice')->middleware('can:BIL.approve')->name('bil.decide');
    Route::post('/{invoice}/{step}', [BillingController::class, 'step'])->whereNumber('invoice')->whereIn('step', ['review', 'submit', 'issue', 'paid', 'void'])->middleware('can.any:BIL.manage,BIL.review,BIL.approve')->name('bil.step');
});
