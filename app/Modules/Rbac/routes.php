<?php

use App\Modules\Rbac\Http\Controllers\AccountController;
use App\Modules\Rbac\Http\Controllers\AssignmentController;
use App\Modules\Rbac\Http\Controllers\RoleController;
use App\Modules\Rbac\Livewire\PermissionPreview;
use App\Modules\Rbac\Livewire\RoleEditor;
use Illuminate\Support\Facades\Route;

/*
| UI-RBAC-01 (portal Management, /settings/access). Setiap rute dijaga `can:` (default deny) dan MFA;
| Action di baliknya memeriksa ulang permission, scope, dan aturan eskalasi.
*/

Route::middleware(['web', 'auth', 'mfa'])->prefix('settings/access')->group(function () {
    Route::get('/', fn () => redirect()->route('rbac.roles'))->middleware('can:RBAC.view')->name('rbac.index');

    Route::middleware('can:RBAC.view')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('rbac.roles');
        Route::get('/roles/{role}', RoleEditor::class)->name('rbac.roles.show');
        Route::get('/assignments', [AssignmentController::class, 'index'])->name('rbac.assignments');
        Route::get('/accounts', [AccountController::class, 'index'])->name('rbac.accounts');
    });

    Route::get('/preview', PermissionPreview::class)->middleware('can:RBAC.preview')->name('rbac.preview');

    Route::post('/roles', [RoleController::class, 'store'])->middleware('can:RBAC.create')->name('rbac.roles.store');
    Route::post('/roles/{role}/versions/{version}/review', [RoleController::class, 'review'])->middleware('can:RBAC.review')->name('rbac.versions.review');
    Route::post('/roles/{role}/versions/{version}/activate', [RoleController::class, 'activate'])->middleware('can:RBAC.update')->name('rbac.versions.activate');
    Route::post('/roles/{role}/revoke', [RoleController::class, 'revoke'])->middleware('can:RBAC.revoke')->name('rbac.roles.revoke');

    Route::post('/assignments/{assignment}/approve', [AssignmentController::class, 'approve'])->middleware('can:RBAC.approve')->name('rbac.assignments.approve');
    Route::post('/assignments/{assignment}/reject', [AssignmentController::class, 'reject'])->middleware('can:RBAC.approve')->name('rbac.assignments.reject');
    Route::post('/assignments/{assignment}/revoke', [AssignmentController::class, 'revoke'])->middleware('can:RBAC.revoke')->name('rbac.assignments.revoke');

    Route::post('/accounts', [AccountController::class, 'store'])->middleware('can:AUTH.create')->name('rbac.accounts.store');
    Route::post('/accounts/{user}/reset-password', [AccountController::class, 'reset'])->middleware('can:AUTH.reset_password')->name('rbac.accounts.reset');
    Route::post('/accounts/{user}/deactivate', [AccountController::class, 'deactivate'])->middleware('can:AUTH.deactivate')->name('rbac.accounts.deactivate');
    Route::post('/accounts/{user}/activate', [AccountController::class, 'activate'])->middleware('can:AUTH.activate')->name('rbac.accounts.activate');
});
