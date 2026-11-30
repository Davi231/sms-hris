<?php

use App\Modules\Document\Http\Controllers\DocumentController;
use App\Modules\Document\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

/*
| UI-DOC-01 (/documents, portal Management dan Employee). Tidak ada tautan publik: berkas hanya lewat rute aplikasi.
| documents.access menerbitkan tautan bertanda tangan berumur pendek setelah izin + scope diperiksa; documents.file memeriksanya ULANG
| (login, pemilik tautan, izin, scope, status) dan mengaudit sebelum mengirim berkas.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('documents')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->middleware('can:DOC.view')->name('documents.index');
    Route::post('/', [DocumentController::class, 'store'])->middleware('can:DOC.create')->name('documents.store');
    Route::get('/versions/{version}/access', [DocumentController::class, 'access'])->middleware('can.any:DOC.view,DOC.download')->name('documents.access');
    Route::get('/file/{version}', FileController::class)->middleware('can.any:DOC.view,DOC.download')->name('documents.file');
    Route::get('/{document}', [DocumentController::class, 'show'])->middleware('can:DOC.view')->name('documents.show');
    Route::post('/{document}/versions', [DocumentController::class, 'newVersion'])->middleware('can:DOC.update')->name('documents.versions.store');
    Route::post('/{document}/archive', [DocumentController::class, 'archive'])->middleware('can:DOC.archive')->name('documents.archive');
});
