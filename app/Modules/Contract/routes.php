<?php

use App\Modules\Contract\Http\Controllers\ContractController;
use App\Modules\Contract\Http\Controllers\MyContractController;
use Illuminate\Support\Facades\Route;

/* UI-CTR-01 (`/contracts` Management; `/employee/contracts` Employee). Portal + `can:`; scope, field, dan pemilik diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('contracts')->group(function () {
    Route::middleware('can:CTR.view')->group(function () {
        Route::get('/', [ContractController::class, 'index'])->name('ctr.index');
        Route::get('/{contract}', [ContractController::class, 'show'])->whereNumber('contract')->name('ctr.show');
        Route::get('/templates', [ContractController::class, 'templates'])->name('ctr.templates');
    });
    Route::get('/{contract}/download/{format}', [ContractController::class, 'download'])->whereNumber('contract')->whereIn('format', ['pdf', 'docx'])->middleware('can:CTR.download')->name('ctr.download');
    Route::get('/{contract}/evidence', [ContractController::class, 'evidence'])->whereNumber('contract')->middleware('can:CTR.download')->name('ctr.evidence');
    Route::middleware('can:CTR.create')->group(function () {
        Route::get('/generate', [ContractController::class, 'generateForm'])->name('ctr.generate');
        Route::post('/generate', [ContractController::class, 'generate'])->name('ctr.generate.store');
        Route::post('/templates', [ContractController::class, 'storeTemplate'])->name('ctr.templates.store');
    });
    Route::post('/templates/{template}', [ContractController::class, 'updateTemplate'])->whereNumber('template')->middleware('can:CTR.update')->name('ctr.templates.update');
    Route::post('/versions/{version}/submit', [ContractController::class, 'submitTemplate'])->whereNumber('version')->middleware('can:CTR.submit')->name('ctr.versions.submit');
    Route::post('/versions/{version}/decide', [ContractController::class, 'decideTemplate'])->whereNumber('version')->middleware('can:CTR.approve')->name('ctr.versions.decide');
    Route::post('/{contract}/submit', [ContractController::class, 'submit'])->whereNumber('contract')->middleware('can:CTR.submit')->name('ctr.submit');
    Route::post('/{contract}/decide', [ContractController::class, 'decide'])->whereNumber('contract')->middleware('can:CTR.approve')->name('ctr.decide');
    Route::post('/{contract}/{step}', [ContractController::class, 'step'])->whereNumber('contract')->whereIn('step', ['send', 'sign', 'terminate', 'cancel'])->middleware('can.any:CTR.update,CTR.approve')->name('ctr.step');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:CTR.view'])->prefix('employee/contracts')->group(function () {
    Route::get('/', [MyContractController::class, 'index'])->name('ctr.mine');
    Route::get('/{contract}', [MyContractController::class, 'show'])->whereNumber('contract')->name('ctr.mine.show');
    Route::get('/{contract}/download/{format}', [MyContractController::class, 'download'])->whereNumber('contract')->whereIn('format', ['pdf', 'docx'])->middleware('can:CTR.download')->name('ctr.mine.download');
});
