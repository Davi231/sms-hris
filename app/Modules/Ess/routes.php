<?php

use App\Modules\Ess\Http\Controllers\EssController;
use Illuminate\Support\Facades\Route;

/* UI-ESS-01. Hanya portal Employee; data milik sendiri. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:ESS.view'])->prefix('employee')->group(function () {
    Route::get('/activity', [EssController::class, 'activity'])->name('ess.activity');
    Route::get('/documents', [EssController::class, 'documents'])->name('ess.documents');
});
