<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman pengembang (mis. /dev/design-system) hanya hidup saat APP_ENV=local.
 * Lapis kedua: rutenya pun hanya didaftarkan di local (bootstrap/app.php).
 */
class EnsureLocalEnvironment
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local'), 404);

        return $next($request);
    }
}
