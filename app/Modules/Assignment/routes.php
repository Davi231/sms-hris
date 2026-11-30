<?php

use App\Modules\Assignment\Http\Controllers\AssignmentController;
use Illuminate\Support\Facades\Route;

/*
| UI-ASN-01 (portal Management, /placements). Setiap rute dijaga `can:` (default deny) dan MFA; controller dan Action memeriksa ulang izin + scope.
| Penempatan tidak punya rute DELETE: diakhiri lewat tanggal selesai atau dibatalkan selagi terjadwal.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('placements')->group(function () {
    Route::get('/', [AssignmentController::class, 'index'])->middleware('can:ASN.view')->name('asn.index');
    Route::get('/{assignment}', [AssignmentController::class, 'show'])->whereNumber('assignment')->middleware('can:ASN.view')->name('asn.show');

    Route::middleware('can:ASN.manage')->group(function () {
        Route::get('/create', [AssignmentController::class, 'create'])->name('asn.create');
        Route::post('/check', [AssignmentController::class, 'check'])->name('asn.check');
        Route::post('/', [AssignmentController::class, 'store'])->name('asn.store');
        Route::get('/{assignment}/mutate', [AssignmentController::class, 'mutateForm'])->whereNumber('assignment')->name('asn.mutate.form');
        Route::post('/{assignment}/mutate/check', [AssignmentController::class, 'mutateCheck'])->whereNumber('assignment')->name('asn.mutate.check');
        Route::post('/{assignment}/mutate', [AssignmentController::class, 'mutate'])->whereNumber('assignment')->name('asn.mutate');
        Route::post('/{assignment}/end', [AssignmentController::class, 'end'])->whereNumber('assignment')->name('asn.end');
        Route::post('/{assignment}/cancel', [AssignmentController::class, 'cancel'])->whereNumber('assignment')->name('asn.cancel');
    });
});
