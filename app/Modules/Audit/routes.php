<?php

use App\Modules\Audit\Http\Controllers\AuditController;
use Illuminate\Support\Facades\Route;

/*
| UI-AUD-01 (/audit). Hanya baca: tidak ada rute ubah/hapus (dijaga test). Akses: salah satu permission AUD,
| lalu isi dibatasi domain dan rentang waktu oleh AuditQuery. Ekspor dan review punya permission sendiri.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('audit')->group(function () {
    Route::get('/', [AuditController::class, 'index'])->middleware('can.any:AUD.view,AUD.review,AUD.security_log')->name('audit.index');
    Route::post('/export', [AuditController::class, 'export'])->middleware('can:AUD.export')->name('audit.export');
    Route::post('/review', [AuditController::class, 'review'])->middleware('can:AUD.review')->name('audit.review');
    Route::get('/{entry}', [AuditController::class, 'show'])->whereNumber('entry')->middleware('can.any:AUD.view,AUD.review,AUD.security_log')->name('audit.show');
});
