<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;

/** "Lupa password?": hanya petunjuk menghubungi admin/HR. Tidak ada pengiriman email dan tidak ada formulir. */
class PasswordHelpController extends Controller
{
    public function __invoke()
    {
        return view('auth::forgot-password');
    }
}
