<?php

namespace Tests\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * Pemeriksa guard 1: setiap rute harus dilindungi otorisasi (middleware `can:`
 * atau policy lewat ->can()), kecuali daftar putih rute publik.
 */
final class RouteGuard
{
    /**
     * Daftar putih. Hanya rute publik Career, rute auth, dan rute teknis.
     * Menambah entri di sini adalah keputusan keamanan: jelaskan alasannya.
     */
    public const PUBLIC_URIS = [
        '/',      // redirect ke /login
        'login',  // auth
        'up',     // health check
    ];

    public const PUBLIC_NAME_PATTERNS = [
        'login.*', 'password.*', 'register', 'register.*', 'logout', 'mfa.*', // auth (AUTH)
        'inbox.*',                        // inbox SENDIRI: query dibatasi penerima = pengguna login
        'approvals.index', 'approvals.show', 'approvals.decide', 'approvals.cancel', // approval: otorisasi per OBJEK (RequestAccess: pemohon/pemegang tugas/peserta/APR.history, selain itu 404) + ApprovalEngine
        'profile.*',                      // profil SENDIRI (auth): tidak membuka data orang lain
        'career.public.*',                // lowongan publik Career
        'locale.update',                  // pengalih bahasa (tamu boleh)
        'livewire.*', 'default.livewire.*', // endpoint internal Livewire (otorisasi di komponen/halaman)
        'storage.local', 'storage.local.upload', // disk lokal: hanya tautan bertanda tangan berumur pendek
    ];

    public const PUBLIC_URI_PREFIXES = ['livewire/'];

    public static function isPublic(Route $route): bool
    {
        if (in_array($route->uri(), self::PUBLIC_URIS, true)) {
            return true;
        }

        if (Str::startsWith($route->uri(), self::PUBLIC_URI_PREFIXES)) {
            return true;
        }

        return $route->getName() !== null && Str::is(self::PUBLIC_NAME_PATTERNS, $route->getName());
    }

    public static function isProtected(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && (Str::startsWith($middleware, 'can:') || Str::startsWith($middleware, 'can.any:')
                || Str::startsWith($middleware, 'Illuminate\\Auth\\Middleware\\Authorize'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<Route>  $routes
     * @return list<string> "METHOD uri" untuk rute yang tidak terlindungi dan tidak masuk daftar putih
     */
    public static function unprotected(iterable $routes): array
    {
        $found = [];

        foreach ($routes as $route) {
            if (! self::isPublic($route) && ! self::isProtected($route)) {
                $found[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        return $found;
    }
}
