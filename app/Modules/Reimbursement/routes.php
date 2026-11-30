<?php

use App\Modules\Reimbursement\Http\Controllers\ClaimController;
use App\Modules\Reimbursement\Http\Controllers\MyClaimController;
use Illuminate\Support\Facades\Route;

/* UI-REI-01 (`/reimbursements` Management; `/employee/reimbursements` Employee). Portal + `can:`; scope dan pemilik diperiksa di controller/Action. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('reimbursements')->group(function () {
    Route::middleware('can:REI.view')->group(function () {
        Route::get('/', [ClaimController::class, 'index'])->name('rei.index');
        Route::get('/{claim}', [ClaimController::class, 'show'])->whereNumber('claim')->name('rei.show');
        Route::get('/{claim}/evidence', [ClaimController::class, 'evidence'])->whereNumber('claim')->middleware('can:REI.download')->name('rei.evidence');
    });
    Route::get('/categories', [ClaimController::class, 'categories'])->middleware('can:REI.configure')->name('rei.categories');
    Route::post('/categories', [ClaimController::class, 'storeCategory'])->middleware('can:REI.configure')->name('rei.categories.store');
    Route::post('/categories/{category}', [ClaimController::class, 'updateCategory'])->whereNumber('category')->middleware('can:REI.configure')->name('rei.categories.update');
    Route::post('/{claim}/decide', [ClaimController::class, 'decide'])->whereNumber('claim')->middleware('can:REI.approve')->name('rei.decide');
    Route::post('/{claim}/{step}', [ClaimController::class, 'step'])->whereNumber('claim')->whereIn('step', ['finance', 'payroll', 'paid', 'detach', 'revoke'])->middleware('can.any:REI.payment,PAY.adjust,REI.approve')->name('rei.step');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:REI.view'])->prefix('employee/reimbursements')->group(function () {
    Route::get('/', [MyClaimController::class, 'index'])->name('rei.mine');
    Route::get('/create', [MyClaimController::class, 'create'])->middleware('can:REI.submit')->name('rei.mine.create');
    Route::post('/', [MyClaimController::class, 'store'])->middleware(['can:REI.submit', 'throttle:20,1'])->name('rei.mine.store');
    Route::get('/{claim}', [MyClaimController::class, 'show'])->whereNumber('claim')->name('rei.mine.show');
    Route::get('/{claim}/evidence', [MyClaimController::class, 'evidence'])->whereNumber('claim')->name('rei.mine.evidence');
    Route::post('/{claim}', [MyClaimController::class, 'update'])->whereNumber('claim')->middleware(['can:REI.submit', 'throttle:20,1'])->name('rei.mine.update');
    Route::post('/{claim}/cancel', [MyClaimController::class, 'cancel'])->whereNumber('claim')->middleware('can:REI.submit')->name('rei.mine.cancel');
});
