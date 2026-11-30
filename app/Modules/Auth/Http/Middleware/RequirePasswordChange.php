<?php

namespace App\Modules\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Password sementara (dari admin) wajib diganti: sebelum itu hanya halaman Profil, keluar, dan pengalih bahasa yang terbuka. */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs('profile.*', 'logout', 'locale.update')) {
            return redirect()->route('profile.edit');
        }

        return $next($request);
    }
}
