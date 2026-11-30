<?php

use App\Modules\ClientPortal\Http\Controllers\ClientController;
use App\Modules\ClientPortal\Http\Controllers\FeedbackController;
use Illuminate\Support\Facades\Route;

/* UI-CPT-01 (`/client`, portal Klien; `/client-feedback`, Management). Portal + `can:`; scope proyek/site diperiksa di server. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.client', 'can:CPT.view'])->prefix('client')->group(function () {
    Route::get('/', [ClientController::class, 'index'])->name('cpt.home');
    Route::get('/export', [ClientController::class, 'export'])->name('cpt.export');
    Route::post('/feedback', [ClientController::class, 'feedback'])->middleware(['can:CPT.feedback', 'throttle:20,1'])->name('cpt.feedback');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management', 'can:CPT.view'])->prefix('client-feedback')->group(function () {
    Route::get('/', [FeedbackController::class, 'index'])->name('cpt.inbox');
    Route::post('/{feedback}', [FeedbackController::class, 'respond'])->whereNumber('feedback')->middleware('can:CPT.review')->name('cpt.respond');
});
