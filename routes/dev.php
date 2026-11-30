<?php

use App\Http\Controllers\Dev\DesignSystemController;
use Illuminate\Support\Facades\Route;

/*
| Pratinjau design system. Didaftarkan HANYA saat APP_ENV=local dan dijaga
| middleware local.only (bootstrap/app.php). Bukan bagian portal; tanpa data nyata.
*/

Route::get('/', [DesignSystemController::class, 'components'])->name('index');
Route::get('/management', [DesignSystemController::class, 'management'])->name('management');
Route::get('/employee', [DesignSystemController::class, 'employee'])->name('employee');
Route::get('/career', [DesignSystemController::class, 'career'])->name('career');
