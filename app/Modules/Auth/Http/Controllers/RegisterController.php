<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Actions\RegisterApplicant;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;

/** Pendaftaran pelamar Career: sederhana, dengan throttle (rute) dan honeypot (kolom "website" harus kosong). */
class RegisterController extends Controller
{
    public function create()
    {
        return view('auth::register');
    }

    public function store(RegisterRequest $request, RegisterApplicant $register, AuditLogger $audit): RedirectResponse
    {
        if ($request->filled('website')) {
            // Honeypot terisi: bot. Pura-pura berhasil, tidak membuat akun.
            $audit->record('auth.register.honeypot', result: 'denied');

            return redirect()->route('login')->with('status', __('auth::auth.register_done'));
        }

        $register->handle($request->string('name'), $request->string('email'), $request->string('password'), app()->getLocale());

        return redirect()->route('login')->with('status', __('auth::auth.register_done'));
    }
}
