<?php

use App\Modules\Dashboard\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

/* UI-DASH-01. Ringkasan tampil di beranda Management (`management.home`); drill-down dan ekspor punya izin sendiri. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management', 'can:DASH.view'])->prefix('dashboard')->group(function () {
    Route::get('/{metric}', [DashboardController::class, 'drill'])->middleware('can:DASH.drill_down')->name('dash.drill');
    Route::get('/{metric}/export', [DashboardController::class, 'export'])->middleware('can:DASH.export')->name('dash.export');
});
