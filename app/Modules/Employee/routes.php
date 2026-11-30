<?php

use App\Modules\Employee\Http\Controllers\EmployeeController;
use App\Modules\Employee\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

/*
| UI-EMP-01 (/people/employees, portal Management dan Employee). Setiap rute dijaga `can:` (default deny) dan MFA; Action di baliknya memeriksa
| ulang izin + scope. Employee tidak punya rute DELETE: dinonaktifkan lewat status. `me` = profil sendiri (scope own).
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('people/employees')->group(function () {
    Route::middleware('can:EMP.view')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])->name('emp.index');
        Route::get('/me', [EmployeeController::class, 'me'])->name('emp.me');
    });

    Route::middleware('can:EMP.import')->group(function () {
        Route::get('/import', [ImportController::class, 'show'])->name('emp.import');
        Route::post('/import', [ImportController::class, 'preview'])->name('emp.import.preview');
        Route::post('/import/apply', [ImportController::class, 'apply'])->name('emp.import.apply');
    });

    Route::post('/', [EmployeeController::class, 'store'])->middleware('can:EMP.create')->name('emp.store');
    Route::get('/{employee}', [EmployeeController::class, 'show'])->middleware('can:EMP.view')->name('emp.show');
    Route::post('/{employee}/profile', [EmployeeController::class, 'updateProfile'])->middleware('can.any:EMP.update,EMP.submit')->name('emp.profile');
    Route::post('/{employee}/employment', [EmployeeController::class, 'changeEmployment'])->middleware('can:EMP.update')->name('emp.employment');
    Route::post('/{employee}/changes', [EmployeeController::class, 'submitChange'])->middleware('can:EMP.submit')->name('emp.changes.store');
    Route::post('/{employee}/validate', [EmployeeController::class, 'validateEmployee'])->middleware('can:EMP.update')->name('emp.validate');
    Route::post('/{employee}/activate', [EmployeeController::class, 'activate'])->middleware('can:EMP.update')->name('emp.activate');
    Route::post('/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->middleware('can:EMP.update')->name('emp.deactivate');
    Route::post('/{employee}/account', [EmployeeController::class, 'linkAccount'])->middleware('can:EMP.update')->name('emp.account');
    Route::post('/{employee}/reveal/{field}', [EmployeeController::class, 'reveal'])->middleware('can:EMP.view')->where('field', 'nik|bank_account')->name('emp.reveal');
});
