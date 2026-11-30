<?php

use App\Modules\Helpdesk\Http\Controllers\HelpdeskController;
use App\Modules\Helpdesk\Http\Controllers\MyTicketController;
use Illuminate\Support\Facades\Route;

/* UI-HLP-01 (`/helpdesk` Management; `/employee/helpdesk` Employee). Portal + `can:`; antrean, scope, dan pemilik diperiksa di controller/Action. Tanpa DELETE. */

$queues = 'HLP.view,HLP.queue_payroll,HLP.queue_tax,HLP.technical_queue,HLP.queue_equipment,HLP.confidential';

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('helpdesk')->group(function () use ($queues) {
    Route::get('/', [HelpdeskController::class, 'index'])->middleware("can.any:{$queues},HLP.configure")->name('hlp.index');
    Route::get('/export', [HelpdeskController::class, 'export'])->middleware('can:HLP.export')->name('hlp.export');
    Route::get('/categories', [HelpdeskController::class, 'categories'])->middleware('can:HLP.configure')->name('hlp.categories');
    Route::post('/categories', [HelpdeskController::class, 'storeCategory'])->middleware('can:HLP.configure')->name('hlp.categories.store');
    Route::post('/categories/{category}', [HelpdeskController::class, 'updateCategory'])->whereNumber('category')->middleware('can:HLP.configure')->name('hlp.categories.update');

    Route::middleware("can.any:{$queues}")->group(function () {
        Route::get('/{ticket}', [HelpdeskController::class, 'show'])->whereNumber('ticket')->name('hlp.show');
        Route::get('/{ticket}/attachments/{message}', [HelpdeskController::class, 'attachment'])->whereNumber(['ticket', 'message'])->name('hlp.attachment');
        Route::post('/{ticket}/reply', [HelpdeskController::class, 'reply'])->whereNumber('ticket')->name('hlp.reply');
        Route::post('/{ticket}/assign', [HelpdeskController::class, 'assign'])->whereNumber('ticket')->name('hlp.assign');
        Route::post('/{ticket}/{step}', [HelpdeskController::class, 'step'])->whereNumber('ticket')->whereIn('step', ['resolve', 'close', 'reopen', 'escalate'])->name('hlp.step');
    });
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:HLP.view'])->prefix('employee/helpdesk')->group(function () {
    Route::get('/', [MyTicketController::class, 'index'])->name('hlp.mine');
    Route::get('/create', [MyTicketController::class, 'create'])->middleware('can:HLP.submit')->name('hlp.mine.create');
    Route::post('/', [MyTicketController::class, 'store'])->middleware('can:HLP.submit')->name('hlp.mine.store');
    Route::get('/{ticket}', [MyTicketController::class, 'show'])->whereNumber('ticket')->name('hlp.mine.show');
    Route::get('/{ticket}/attachments/{message}', [MyTicketController::class, 'attachment'])->whereNumber(['ticket', 'message'])->name('hlp.mine.attachment');
    Route::post('/{ticket}/reply', [MyTicketController::class, 'reply'])->whereNumber('ticket')->middleware('can:HLP.submit')->name('hlp.mine.reply');
    Route::post('/{ticket}/{step}', [MyTicketController::class, 'step'])->whereNumber('ticket')->whereIn('step', ['close', 'reopen'])->middleware('can:HLP.submit')->name('hlp.mine.step');
});
