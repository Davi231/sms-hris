<?php

use App\Modules\Guide\Http\Controllers\GuideController;
use Illuminate\Support\Facades\Route;

/* Panduan pemakaian per portal. Hanya teks bantuan; topik disaring menurut izin pengguna. */

foreach (['management' => ['guide', 'guide.'], 'employee' => ['employee/guide', 'guide.employee.'], 'client' => ['client/guide', 'guide.client.']] as $portal => [$prefix, $name]) {
    Route::middleware(['web', 'auth', 'mfa', 'can:PORTAL.'.$portal])->prefix($prefix)->group(function () use ($portal, $name) {
        Route::get('/', [GuideController::class, 'index'])->defaults('portal', $portal)->name($name.'index');
        Route::get('/{topic}', [GuideController::class, 'show'])->defaults('portal', $portal)->name($name.'show');
    });
}
