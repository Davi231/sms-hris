<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

/*
| Rute publik (daftar putih guard test): tamu/auth dan pengalih bahasa.
| Rute portal Management/Employee wajib berotorisasi dan ditambahkan per modul.
*/

Route::redirect('/', '/login');

Route::post('/locale', LocaleController::class)
    ->middleware('throttle:60,1')
    ->name('locale.update');
