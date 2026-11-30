<?php

use Illuminate\Support\Facades\Route;

/*
| /dev/design-system hanya hidup saat APP_ENV=local. Dua lapis: rute hanya
| didaftarkan di local (bootstrap/app.php) dan middleware local.only menolak
| di luar local meskipun rute terdaftar.
*/

function registerDevRoutes(): void
{
    Route::middleware(['web', 'local.only'])
        ->prefix('dev/design-system')
        ->name('dev.design-system.')
        ->group(base_path('routes/dev.php'));

    // Rute didaftarkan setelah boot: segarkan pencarian nama untuk route().
    Route::getRoutes()->refreshNameLookups();
}

it('does not register the preview routes outside local', function () {
    // Lingkungan test = testing, bukan local.
    expect(Route::has('dev.design-system.index'))->toBeFalse();

    $this->get('/dev/design-system')->assertNotFound();
    $this->get('/dev/design-system/management')->assertNotFound();
});

it('refuses the preview in production even if the routes were registered', function (string $env) {
    app()->detectEnvironment(fn () => $env);
    registerDevRoutes();

    foreach (['', '/management', '/employee', '/career'] as $path) {
        $this->get('/dev/design-system'.$path)->assertNotFound();
    }
})->with(['production', 'staging', 'testing']);

it('serves the preview pages only in local', function () {
    app()->detectEnvironment(fn () => 'local');
    registerDevRoutes();

    $this->get('/dev/design-system')->assertOk()->assertSee('Design system')->assertSee('Token warna');
    $this->get('/dev/design-system/management')->assertOk()->assertSee('Dashboard');
    $this->get('/dev/design-system/employee')->assertOk()->assertSee('Clock In');
    $this->get('/dev/design-system/career')->assertOk()->assertSee('Lowongan terbaru');
});

it('makes the preview search, filter and sort work on sample data', function () {
    app()->detectEnvironment(fn () => 'local');
    registerDevRoutes();

    $this->get('/dev/design-system?search=alfa')->assertOk()->assertSee('Contoh Satu')->assertDontSee('Contoh Dua<', false);
    $this->get('/dev/design-system?search=zzz-tidak-ada')->assertOk()->assertSee('Tidak ada hasil');
    $this->get('/dev/design-system?status=approved&sort=name&direction=desc')->assertOk()->assertSee('aria-sort="descending"', false);
});
