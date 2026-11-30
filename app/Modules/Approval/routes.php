<?php

use App\Modules\Approval\Http\Controllers\ApprovalController;
use App\Modules\Approval\Http\Controllers\DelegationController;
use App\Modules\Approval\Http\Controllers\WorkflowController;
use App\Modules\Approval\Livewire\WorkflowEditor;
use Illuminate\Support\Facades\Route;

/*
| Persetujuan. `approvals.index|show|decide|cancel` tanpa `can:` karena otorisasinya per objek (RequestAccess: pemohon,
| pemegang tugas, peserta, atau APR.history dalam scope; selain itu 404) dan keputusan diperiksa ulang ApprovalEngine.
| Delegasi: APR.delegate. Workflow: APR.configure / APR.publish (settings/approvals).
*/

Route::middleware(['web', 'auth', 'mfa'])->group(function () {
    Route::middleware('can:APR.delegate')->group(function () {
        Route::get('/approvals/delegations', [DelegationController::class, 'index'])->name('approvals.delegations');
        Route::post('/approvals/delegations', [DelegationController::class, 'store'])->name('approvals.delegations.store');
        Route::post('/approvals/delegations/{delegation}/revoke', [DelegationController::class, 'revoke'])->name('approvals.delegations.revoke');
    });

    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::get('/approvals/{approval}', [ApprovalController::class, 'show'])->name('approvals.show');
    Route::post('/approvals/{approval}/decide', [ApprovalController::class, 'decide'])->name('approvals.decide');
    Route::post('/approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])->name('approvals.cancel');

    Route::prefix('settings/approvals')->group(function () {
        Route::get('/workflows', [WorkflowController::class, 'index'])->middleware('can.any:APR.configure,APR.publish')->name('approvals.workflows');
        Route::get('/workflows/new', WorkflowEditor::class)->middleware('can:APR.configure')->name('approvals.workflows.create');
        Route::get('/workflows/{workflow}', WorkflowEditor::class)->middleware('can:APR.configure')->name('approvals.workflows.edit');
        Route::post('/workflows/{workflow}/activate', [WorkflowController::class, 'activate'])->middleware('can:APR.publish')->name('approvals.workflows.activate');
    });
});
