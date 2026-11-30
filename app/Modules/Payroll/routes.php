<?php

use App\Modules\Payroll\Http\Controllers\MyPayslipController;
use App\Modules\Payroll\Http\Controllers\PayrollController;
use Illuminate\Support\Facades\Route;

/* UI-PAY-01 (`/payroll`; `/employee/payslips`). Portal + `can:`; scope batch dan field gaji/rekening diperiksa di controller/Action. Tanpa DELETE. */

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.management'])->prefix('payroll')->group(function () {
    Route::middleware('can:PAY.view')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('pay.index');
        Route::get('/{period}', [PayrollController::class, 'show'])->whereNumber('period')->name('pay.show');
        Route::get('/{period}/slips/{result}', [PayrollController::class, 'slip'])->whereNumber(['period', 'result'])->name('pay.slip');
    });
    Route::get('/salaries', [PayrollController::class, 'salaries'])->middleware('can:PAY.view')->name('pay.salaries');
    Route::post('/salaries', [PayrollController::class, 'saveSalary'])->middleware('can:PAY.adjust')->name('pay.salaries.save');
    Route::post('/', [PayrollController::class, 'store'])->middleware('can.any:PAY.calculate,PAY.adjust')->name('pay.store');
    Route::post('/{period}/adjustments', [PayrollController::class, 'adjust'])->whereNumber('period')->middleware('can:PAY.adjust')->name('pay.adjust');
    Route::post('/{period}/decide', [PayrollController::class, 'decide'])->whereNumber('period')->middleware('can:PAY.approve')->name('pay.decide');
    Route::post('/{period}/payments', [PayrollController::class, 'pay'])->whereNumber('period')->middleware('can:PAY.payment')->name('pay.payments');
    Route::get('/{period}/bank', [PayrollController::class, 'bank'])->whereNumber('period')->middleware('can:PAY.payment')->name('pay.bank');
    Route::post('/{period}/{step}', [PayrollController::class, 'step'])->whereNumber('period')->whereIn('step', ['cutoff', 'calculate', 'review', 'submit', 'reopen', 'publish', 'prepare', 'void_export', 'reconcile', 'close'])
        ->middleware('can.any:PAY.calculate,PAY.review,PAY.submit,PAY.adjust,PAY.publish,PAY.payment,PAY.reconcile')->name('pay.step');
});

Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.employee', 'can:PAY.view'])->prefix('employee/payslips')->group(function () {
    Route::get('/', [MyPayslipController::class, 'index'])->name('pay.mine');
    Route::get('/{result}', [MyPayslipController::class, 'show'])->whereNumber('result')->name('pay.mine.show');
    Route::get('/{result}/pdf', [MyPayslipController::class, 'download'])->whereNumber('result')->middleware('can:PAY.download')->name('pay.mine.download');
});
