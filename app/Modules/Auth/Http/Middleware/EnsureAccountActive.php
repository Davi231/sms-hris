<?php

namespace App\Modules\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setiap request terautentikasi (UX-09):
 *  - akun yang tidak lagi Active, atau sesi dengan epoch lama (penonaktifan, reset admin, ganti password di perangkat lain),
 *    langsung dikeluarkan pada request berikutnya;
 *  - halaman terautentikasi diberi no-store agar tidak tersisa di cache peramban/proxy.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            $epoch = $request->session()->get('auth.epoch');

            if (! $user->isActive() || ($epoch !== null && (int) $epoch !== $user->session_epoch)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login');
            }

            if ($epoch === null) {
                $request->session()->put('auth.epoch', $user->session_epoch); // sesi dari remember cookie
            }
        }

        $response = $next($request);

        if (Auth::check()) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
