<?php

use App\Modules\Offboarding\Http\Controllers\MyOffboardingController;
use App\Modules\Offboarding\Http\Controllers\OffboardingController;
use Illuminate\Support\Facades\Route;

/* UI-OFF-01 (`/offboarding` Management; `/employee/offboarding` Employee). Portal + `can:`; scope diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management', 'can:OFF.view'])->prefix('offboarding')->group(function () {
    Route::get('/', [OffboardingController::class, 'index'])->name('off.index');
    Route::get('/{case}', [OffboardingController::class, 'show'])->whereNumber('case')->name('off.show');
    Route::post('/', [OffboardingController::class, 'store'])->middleware('can:OFF.create')->name('off.store');
    Route::post('/{case}/resubmit', [OffboardingController::class, 'resubmit'])->whereNumber('case')->middleware('can:OFF.submit')->name('off.resubmit');
    Route::post('/{case}/decide', [OffboardingController::class, 'decide'])->whereNumber('case')->middleware('can:OFF.approve')->name('off.decide');
    Route::post('/{case}/{step}', [OffboardingController::class, 'step'])->whereNumber('case')->whereIn('step', ['refresh', 'item', 'waive', 'revoke', 'send', 'review', 'complete', 'archive', 'cancel'])
        ->middleware('can.any:OFF.update,OFF.approve,OFF.settle')->name('off.step');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:OFF.view'])->get('/employee/offboarding', MyOffboardingController::class)->name('off.mine');
