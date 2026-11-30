<?php

use App\Modules\Recruitment\Http\Controllers\PipelineController;
use App\Modules\Recruitment\Http\Controllers\VacancyController;
use Illuminate\Support\Facades\Route;

/*
| UI-ATS-01 bagian lowongan (`/recruitment`). Setiap rute dijaga portal + `can:`/`can.any:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Tanpa DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('recruitment')->group(function () {
    Route::middleware('can:ATS.view')->group(function () {
        Route::get('/', [VacancyController::class, 'index'])->name('ats.index');
        Route::get('/{vacancy}', [VacancyController::class, 'show'])->whereNumber('vacancy')->name('ats.show');
    });

    Route::middleware('can:ATS.create')->group(function () {
        Route::get('/create', [VacancyController::class, 'create'])->name('ats.create');
        Route::post('/', [VacancyController::class, 'store'])->name('ats.store');
    });

    Route::post('/{vacancy}', [VacancyController::class, 'update'])->whereNumber('vacancy')->middleware('can:ATS.update')->name('ats.update');
    Route::post('/{vacancy}/submit', [VacancyController::class, 'submit'])->whereNumber('vacancy')->middleware('can:ATS.submit')->name('ats.submit');
    Route::post('/{vacancy}/decide', [VacancyController::class, 'decide'])->whereNumber('vacancy')->middleware('can:ATS.approve')->name('ats.decide');
    Route::post('/{vacancy}/close', [VacancyController::class, 'close'])->whereNumber('vacancy')->middleware('can.any:ATS.update,ATS.approve')->name('ats.close');
});

// ATS-002..005: kandidat, tahap, wawancara, penawaran, perekrutan.
Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('recruitment')->group(function () {
    Route::middleware('can:ATS.view')->group(function () {
        Route::get('/{vacancy}/candidates', [PipelineController::class, 'candidates'])->whereNumber('vacancy')->name('ats.candidates');
        Route::get('/candidates/{application}', [PipelineController::class, 'candidate'])->whereNumber('application')->name('ats.candidate');
    });
    Route::get('/candidates/{application}/cv', [PipelineController::class, 'cv'])->whereNumber('application')->middleware('can:CAR.download')->name('ats.candidate.cv');

    Route::prefix('candidates/{application}')->whereNumber('application')->group(function () {
        Route::post('/move', [PipelineController::class, 'move'])->middleware('can:ATS.screen')->name('ats.move');
        Route::post('/reject', [PipelineController::class, 'reject'])->middleware('can:ATS.screen')->name('ats.reject');
        Route::post('/reopen', [PipelineController::class, 'reopen'])->middleware('can:ATS.screen')->name('ats.reopen');
        Route::post('/interviews', [PipelineController::class, 'schedule'])->middleware('can:ATS.schedule')->name('ats.interview');
        Route::post('/offers', [PipelineController::class, 'offer'])->middleware('can:ATS.create')->name('ats.offer');
        Route::post('/hire', [PipelineController::class, 'hire'])->middleware('can:ATS.approve')->name('ats.hire');
    });
    Route::post('/interviews/{interview}', [PipelineController::class, 'record'])->whereNumber('interview')->middleware('can:ATS.schedule')->name('ats.interview.record');
    Route::post('/offers/{offer}/submit', [PipelineController::class, 'submitOffer'])->whereNumber('offer')->middleware('can:ATS.submit')->name('ats.offer.submit');
    Route::post('/offers/{offer}/decide', [PipelineController::class, 'decideOffer'])->whereNumber('offer')->middleware('can:ATS.approve')->name('ats.offer.decide');
    Route::post('/offers/{offer}/response', [PipelineController::class, 'respondOffer'])->whereNumber('offer')->middleware('can:ATS.update')->name('ats.offer.response');

    Route::middleware('can:ATS.update')->group(function () {
        Route::get('/stages', [PipelineController::class, 'stages'])->name('ats.stages');
        Route::post('/stages', [PipelineController::class, 'saveStages'])->name('ats.stages.save');
    });
});
