<?php

use App\Modules\Report\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/* UI-RPT-01 (`/reports`, Management). Izin ekspor terpisah dari lihat; scope dan field diperiksa di ReportAccess dan ReportBuilder. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management', 'can:RPT.view'])->prefix('reports')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('rpt.index');
    Route::post('/exports', [ReportController::class, 'store'])->middleware(['can:RPT.export', 'throttle:20,1'])->name('rpt.export');
    Route::get('/exports/{export}/download', [ReportController::class, 'download'])->whereNumber('export')->middleware('can:RPT.export')->name('rpt.download');
});
