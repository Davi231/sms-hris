<?php

use App\Modules\Notification\Http\Controllers\DeliveryLogController;
use App\Modules\Notification\Http\Controllers\InboxController;
use Illuminate\Support\Facades\Route;

/*
| Inbox (milik sendiri; whitelist guard `inbox.*`: query selalu dibatasi penerima) dan delivery log
| (/settings/notifications, NTF.view_log / NTF.retry).
*/

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::post('/inbox/read-all', [InboxController::class, 'readAll'])->name('inbox.read-all');
    Route::get('/inbox/{publicId}', [InboxController::class, 'open'])->name('inbox.open');
    Route::post('/inbox/{publicId}/read', [InboxController::class, 'read'])->name('inbox.read');
});

Route::middleware(['web', 'auth', 'mfa'])->prefix('settings/notifications')->group(function () {
    Route::get('/', [DeliveryLogController::class, 'index'])->middleware('can.any:NTF.view_log,NTF.retry')->name('ntf.log');
    Route::post('/{delivery}/retry', [DeliveryLogController::class, 'retry'])->middleware('can:NTF.retry')->name('ntf.retry');
});
