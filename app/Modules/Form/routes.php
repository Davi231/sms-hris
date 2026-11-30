<?php

use App\Modules\Form\Http\Controllers\AssignmentController;
use App\Modules\Form\Http\Controllers\DraftController;
use App\Modules\Form\Http\Controllers\PublicationController;
use App\Modules\Form\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

/*
| UI-FRM-01 (`/form-templates`, hanya Management). Setiap rute dijaga portal + `can:` (default deny) dan MFA; controller dan Action memeriksa
| ulang izin + scope. Tidak ada rute DELETE: field draf dihapus lewat POST, selebihnya dipensiunkan atau diakhiri.
*/

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('form-templates')->group(function () {
    Route::middleware('can:FRM.view')->group(function () {
        Route::get('/', [TemplateController::class, 'index'])->name('frm.index');
        Route::get('/applicable', [TemplateController::class, 'applicable'])->name('frm.applicable');
        Route::get('/{template}', [TemplateController::class, 'show'])->whereNumber('template')->name('frm.show');
        Route::get('/{template}/versions/{version}/preview', [TemplateController::class, 'preview'])->whereNumber(['template', 'version'])->name('frm.preview');
    });

    Route::middleware('can:FRM.configure')->group(function () {
        Route::get('/create', [TemplateController::class, 'create'])->name('frm.create');
        Route::post('/', [DraftController::class, 'store'])->name('frm.store');
        Route::post('/{template}/draft', [DraftController::class, 'start'])->whereNumber('template')->name('frm.draft.start');
        Route::post('/{template}/draft/details', [DraftController::class, 'update'])->whereNumber('template')->name('frm.draft.update');
        Route::post('/{template}/draft/discard', [DraftController::class, 'discard'])->whereNumber('template')->name('frm.draft.discard');
        Route::post('/{template}/fields', [DraftController::class, 'storeField'])->whereNumber('template')->name('frm.fields.store');
        Route::get('/{template}/fields/{field}/edit', [TemplateController::class, 'editField'])->whereNumber(['template', 'field'])->name('frm.fields.edit');
        Route::post('/{template}/fields/{field}', [DraftController::class, 'updateField'])->whereNumber(['template', 'field'])->name('frm.fields.update');
        Route::post('/{template}/fields/{field}/move', [DraftController::class, 'moveField'])->whereNumber(['template', 'field'])->name('frm.fields.move');
        Route::post('/{template}/fields/{field}/remove', [DraftController::class, 'removeField'])->whereNumber(['template', 'field'])->name('frm.fields.remove');
    });

    Route::middleware('can:FRM.publish')->group(function () {
        Route::post('/{template}/publish', [PublicationController::class, 'publish'])->whereNumber('template')->name('frm.publish');
        Route::post('/{template}/retire', [PublicationController::class, 'retire'])->whereNumber('template')->name('frm.retire');
    });

    Route::middleware('can:FRM.assign')->group(function () {
        Route::post('/{template}/assignments', [AssignmentController::class, 'store'])->whereNumber('template')->name('frm.assignments.store');
        Route::post('/{template}/assignments/{assignment}/end', [AssignmentController::class, 'end'])->whereNumber(['template', 'assignment'])->name('frm.assignments.end');
    });
});
