<?php

use App\Modules\Kpi\Http\Controllers\AssessmentController;
use App\Modules\Kpi\Http\Controllers\MyKpiController;
use App\Modules\Kpi\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

/*
| UI-KPI-01 (`/kpi` Management; `/employee/kpi` Employee). Setiap rute dijaga portal + `can:` (default deny) dan MFA;
| controller dan Action memeriksa ulang izin + scope. Tanpa DELETE.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('kpi')->group(function () {
    Route::middleware('can:KPI.view')->group(function () {
        Route::get('/', [AssessmentController::class, 'index'])->name('kpi.index');
        Route::get('/{assessment}', [AssessmentController::class, 'show'])->whereNumber('assessment')->name('kpi.show');
        Route::get('/templates', [TemplateController::class, 'index'])->name('kpi.templates');
        Route::get('/templates/{template}', [TemplateController::class, 'show'])->whereNumber('template')->name('kpi.templates.show');
    });

    Route::middleware('can:KPI.configure')->group(function () {
        Route::get('/templates/create', [TemplateController::class, 'create'])->name('kpi.templates.create');
        Route::post('/templates', [TemplateController::class, 'store'])->name('kpi.templates.store');
        Route::prefix('templates/{template}')->whereNumber(['template', 'indicator'])->group(function () {
            Route::post('/draft', [TemplateController::class, 'startDraft'])->name('kpi.templates.draft.start');
            Route::post('/draft/update', [TemplateController::class, 'saveDraft'])->name('kpi.templates.draft.update');
            Route::post('/draft/discard', [TemplateController::class, 'discardDraft'])->name('kpi.templates.draft.discard');
            Route::post('/activate', [TemplateController::class, 'activate'])->name('kpi.templates.activate');
            Route::post('/retire', [TemplateController::class, 'retire'])->name('kpi.templates.retire');
            Route::post('/indicators', [TemplateController::class, 'addIndicator'])->name('kpi.indicators.store');
            Route::get('/indicators/{indicator}', [TemplateController::class, 'editIndicator'])->name('kpi.indicators.edit');
            Route::post('/indicators/{indicator}', [TemplateController::class, 'updateIndicator'])->name('kpi.indicators.update');
            Route::post('/indicators/{indicator}/remove', [TemplateController::class, 'removeIndicator'])->name('kpi.indicators.remove');
        });
    });

    Route::middleware('can:KPI.assign')->group(function () {
        Route::get('/assign', [AssessmentController::class, 'assignForm'])->name('kpi.assign.form');
        Route::post('/assign', [AssessmentController::class, 'assign'])->name('kpi.assign.store');
    });

    Route::prefix('{assessment}')->whereNumber(['assessment', 'indicator'])->group(function () {
        Route::post('/indicators/{indicator}/target', [AssessmentController::class, 'changeTarget'])->middleware('can:KPI.assign')->name('kpi.target');
        Route::post('/cancel', [AssessmentController::class, 'cancel'])->middleware('can:KPI.assign')->name('kpi.cancel');
        Route::post('/indicators/{indicator}/input', [AssessmentController::class, 'saveInput'])->middleware('can:KPI.calculate')->name('kpi.input');
        Route::post('/calculate', [AssessmentController::class, 'calculate'])->middleware('can:KPI.calculate')->name('kpi.calculate');
        Route::post('/reopen', [AssessmentController::class, 'reopen'])->middleware('can:KPI.calculate')->name('kpi.reopen');
        Route::post('/submit', [AssessmentController::class, 'submit'])->middleware('can:KPI.submit')->name('kpi.submit');
        Route::post('/review', [AssessmentController::class, 'review'])->middleware('can:KPI.review')->name('kpi.review');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:KPI.view'])->prefix('employee/kpi')->group(function () {
    Route::get('/', [MyKpiController::class, 'index'])->name('kpi.mine');
    Route::get('/{assessment}', [MyKpiController::class, 'show'])->whereNumber('assessment')->name('kpi.mine.show');
});
