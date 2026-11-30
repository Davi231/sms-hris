<?php

use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;
use Tests\Support\MasterGuard;
use Tests\Support\Models\BareMaster;
use Tests\Support\Models\SoftDeleteMaster;
use Tests\Support\Models\StatusMaster;

/*
| GUARD 2 — Master yang sudah dirujuk (employee, klien, proyek, site, jabatan,
| unit, template) memakai SoftDeletes atau kolom nonaktif, dan tidak punya rute
| DELETE. Daftar master: tests/Guards/masters.php.
|
| PERLU DIPERLUAS: daftarkan setiap model master saat modulnya dibangun (EMP, ORG,
| CLI, PRO, SITE, CTR). Saat ini daftar kosong, jadi pemeriksaan nyata baru
| berjalan lewat model uji di tests/Support/Models.
*/

it('has every registered master on soft delete or status deactivation', function () {
    expect(MasterGuard::modelViolations(MasterGuard::registry()))->toBe([]);
});

it('requires master models found in modules to be registered', function () {
    expect(MasterGuard::unregistered())->toBe([]);
});

it('has no DELETE route on a registered master', function () {
    expect(MasterGuard::deleteRoutes(Route::getRoutes(), MasterGuard::registry()))->toBe([]);
});

it('flags a master without soft delete or deactivation (the guard itself works)', function () {
    $violations = MasterGuard::modelViolations([SoftDeleteMaster::class, StatusMaster::class, BareMaster::class]);

    expect(array_keys($violations))->toBe([BareMaster::class]);
});

it('flags a DELETE route on a master resource (the guard itself works)', function () {
    $delete = new RouteObject('DELETE', 'management/bare-masters/{id}', fn () => 'x');
    $other = new RouteObject('DELETE', 'management/drafts/{id}', fn () => 'x');
    $get = new RouteObject('GET', 'management/bare-masters', fn () => 'x');

    expect(MasterGuard::deleteRoutes([$delete, $other, $get], [BareMaster::class]))
        ->toBe(['DELETE management/bare-masters/{id}']);
});
