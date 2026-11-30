<?php

use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;
use Tests\Support\RouteGuard;

/*
| GUARD 1 — Setiap rute dilindungi otorisasi (middleware `can:` atau policy lewat
| ->can()). Daftar putih (RouteGuard::PUBLIC_*) hanya rute publik Career, auth,
| dan teknis. Default deny: rute baru tanpa `can:` membuat guard ini gagal.
|
| PERLU DIPERLUAS: saat modul pertama menambah rute portal, pastikan rute itu
| lolos tanpa menambah daftar putih. Rute publik Career baru wajib bernama
| `career.public.*`.
*/

it('has no route without authorization outside the public allowlist', function () {
    expect(RouteGuard::unprotected(Route::getRoutes()))->toBe([]);
});

it('detects an unprotected route (the guard itself works)', function () {
    $open = new RouteObject('GET', 'management/employees', fn () => 'x');
    $auditOnly = (new RouteObject('GET', 'management/payroll', fn () => 'x'))->middleware('auth');
    $guarded = (new RouteObject('GET', 'management/employees/{id}', fn () => 'x'))->middleware(['auth', 'can:EMP.view']);
    $public = (new RouteObject('GET', 'login', fn () => 'x'));

    expect(RouteGuard::unprotected([$open, $auditOnly, $guarded, $public]))->toBe([
        'GET|HEAD management/employees',
        'GET|HEAD management/payroll',
    ]);
});

it('accepts routes protected with ->can()', function () {
    $route = (new RouteObject('GET', 'management/employees', fn () => 'x'))->can('view', 'employee');

    expect(RouteGuard::unprotected([$route]))->toBe([]);
});
