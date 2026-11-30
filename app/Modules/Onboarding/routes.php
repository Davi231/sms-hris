<?php

use App\Modules\Onboarding\Http\Controllers\OnboardingController;
use Illuminate\Support\Facades\Route;

/* UI-ONB-01 (`/onboarding`). Portal + `can:`; scope unit diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('onboarding')->group(function () {
    Route::middleware('can:ONB.view')->group(function () {
        Route::get('/', [OnboardingController::class, 'index'])->name('onb.index');
        Route::get('/{case}', [OnboardingController::class, 'show'])->whereNumber('case')->name('onb.show');
    });
    Route::post('/', [OnboardingController::class, 'store'])->middleware('can:ONB.create')->name('onb.store');
    Route::post('/items/{item}', [OnboardingController::class, 'item'])->whereNumber('item')->middleware('can.any:ONB.update,ONB.approve')->name('onb.item');
    Route::post('/{case}/{step}', [OnboardingController::class, 'step'])->whereNumber('case')->whereIn('step', ['pic', 'verify', 'ready', 'activate', 'cancel'])->middleware('can.any:ONB.update,ONB.approve')->name('onb.step');
    Route::middleware('can:ONB.update')->group(function () {
        Route::get('/requirements', [OnboardingController::class, 'requirements'])->name('onb.requirements');
        Route::post('/requirements', [OnboardingController::class, 'saveRequirements'])->name('onb.requirements.save');
    });
});
