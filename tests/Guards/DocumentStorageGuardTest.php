<?php

/*
| GUARD 8 (DOC, NFR-02/03, BR-07) — Dokumen privat: disk `documents` tidak boleh punya URL publik, visibilitas harus private,
| dan tidak ada disk lain yang dipakai kode modul Document. Menggagalkan guard ini = cacat kritis; jangan dilonggarkan.
*/

it('keeps the documents disk private and without a public URL', function () {
    $disk = config('filesystems.disks.documents');

    expect($disk)->not->toBeNull()->and($disk['driver'])->toBe('local')->and($disk['visibility'])->toBe('private')
        ->and($disk)->not->toHaveKeys(['url', 'serve'])->and($disk['root'])->not->toContain('public');
});

it('only lets the Document module use the documents disk', function () {
    $offenders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules/Document'))) as $file) {
        if (! str_ends_with((string) $file, '.php') || str_contains((string) $file, '/Tests/')) {
            continue;
        }

        $source = file_get_contents((string) $file);

        if (preg_match('/Storage::(disk\(\s*\'(?!documents\')|url|temporaryUrl)|->temporaryUrl\(|disk\(\s*\'public\'/', $source)) {
            $offenders[] = (string) $file;
        }
    }

    expect($offenders)->toBe([]);
});

it('has no route that serves document files without authorisation', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'documents'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        expect(in_array('auth', $middleware, true))->toBeTrue("Rute {$route->uri()} harus memakai auth");
    }
});
