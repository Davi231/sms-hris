<?php

use App\Http\Middleware\EnsureLocalEnvironment;
use App\Http\Middleware\SetLocale;
use App\Modules\Audit\Http\Middleware\AssignCorrelationId;
use App\Modules\Auth\Http\Middleware\EnsureAccountActive;
use App\Modules\Auth\Http\Middleware\EnsureMfa;
use App\Modules\Auth\Http\Middleware\RequirePasswordChange;
use App\Modules\Auth\Support\PortalResolver;
use App\Support\Audit\CorrelationId;
use App\Support\Scope\AuthorizeAny;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Pratinjau design system: hanya terdaftar di local.
            if (app()->environment('local')) {
                Route::middleware(['web', 'local.only'])
                    ->prefix('dev/design-system')
                    ->name('dev.design-system.')
                    ->group(base_path('routes/dev.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Setelah StartSession dan EncryptCookies, agar session/cookie terbaca.
        $middleware->alias(['local.only' => EnsureLocalEnvironment::class, 'mfa' => EnsureMfa::class, 'can.any' => AuthorizeAny::class]);
        $middleware->web(append: [AssignCorrelationId::class, SetLocale::class, EnsureAccountActive::class, RequirePasswordChange::class]);
        // Pengguna yang sudah login diarahkan ke portal sesuai hak yang berlaku.
        $middleware->redirectUsersTo(fn (Request $request) => app(PortalResolver::class)->homeFor($request->user()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Setiap galat yang dilaporkan membawa ID referensi yang ditampilkan kepada pengguna (halaman 500).
        $exceptions->context(fn () => ['reference' => app(CorrelationId::class)->get()]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
