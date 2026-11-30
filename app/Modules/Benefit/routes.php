<?php

use App\Modules\Benefit\Http\Controllers\BenefitController;
use Illuminate\Support\Facades\Route;

/* UI-BEN-01 (`/benefits`; `/employee/benefits`). Portal + `can:`; scope diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('benefits')->group(function () {
    Route::get('/', [BenefitController::class, 'index'])->middleware('can:BEN.view')->name('ben.index');
    Route::get('/reconciliation', [BenefitController::class, 'reconciliation'])->middleware('can:BEN.reconcile')->name('ben.reconciliation');
    Route::post('/programs', [BenefitController::class, 'program'])->middleware('can:BEN.manage')->name('ben.programs');
    Route::post('/enrollments', [BenefitController::class, 'enroll'])->middleware('can:BEN.maintain')->name('ben.enrollments');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:BEN.view'])->get('/employee/benefits', [BenefitController::class, 'mine'])->name('ben.mine');
