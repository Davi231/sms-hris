<?php

use App\Modules\Assessment\Http\Controllers\AssessmentController;
use Illuminate\Support\Facades\Route;

/* UI-ASM-01 (`/assessments`). Portal + `can:` + pemeriksaan scope dan penilai di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('assessments')->group(function () {
    Route::middleware('can:ASM.view')->group(function () {
        Route::get('/', [AssessmentController::class, 'index'])->name('asm.index');
        Route::get('/{assessment}', [AssessmentController::class, 'show'])->whereNumber('assessment')->name('asm.show');
        Route::get('/compare/{vacancy}', [AssessmentController::class, 'compare'])->whereNumber('vacancy')->name('asm.compare');
        Route::get('/templates', [AssessmentController::class, 'templates'])->name('asm.templates');
    });
    Route::post('/templates', [AssessmentController::class, 'storeTemplate'])->middleware('can:ASM.create')->name('asm.templates.store');
    Route::post('/templates/{template}', [AssessmentController::class, 'updateTemplate'])->whereNumber('template')->middleware('can:ASM.update')->name('asm.templates.update');
    Route::post('/templates/{template}/retire', [AssessmentController::class, 'retireTemplate'])->whereNumber('template')->middleware('can:ASM.update')->name('asm.templates.retire');
    Route::post('/candidates/{application}', [AssessmentController::class, 'assign'])->whereNumber('application')->middleware('can:ASM.create')->name('asm.assign');
    Route::post('/{assessment}', [AssessmentController::class, 'save'])->whereNumber('assessment')->middleware('can:ASM.submit')->name('asm.save');
    Route::post('/{assessment}/decide', [AssessmentController::class, 'decide'])->whereNumber('assessment')->middleware('can:ASM.approve')->name('asm.decide');
    Route::post('/{assessment}/reopen', [AssessmentController::class, 'reopen'])->whereNumber('assessment')->middleware('can:ASM.review')->name('asm.reopen');
});
