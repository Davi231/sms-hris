<?php

use App\Models\User;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
| Keputusan pemilik proyek: Super Admin dapat membuka semua menu yang sudah ada (hanya lihat). TODO-DEC-08.
| Modul baru yang menambah menu harus ikut memberi Super Admin hak lihatnya, atau test ini gagal. Pengecualian: gaji dan pajak (aturan 12).
*/

it('lets the bootstrapped Super Admin open every management menu and tab that exists', function () {
    $this->seed(RbacSeeder::class);
    $admin = User::factory()->create(['email' => 'admin@sms-hris.test']);
    Artisan::call('rbac:bootstrap-admin', ['email' => $admin->email]);
    $this->actingAs($admin->fresh());

    $routes = collect(config('navigation.management'))
        ->flatMap(fn (array $item) => collect($item['routes'] ?? [])->pluck(0))
        ->filter(fn (string $name) => Route::has($name));

    expect($routes)->not->toBeEmpty();

    $statuses = $routes->mapWithKeys(fn (string $name) => [$name => $this->get(route($name))->getStatusCode()]);

    // CLAUDE.md aturan 12: Super Admin bukan otomatis pembaca gaji dan pajak, jadi kedua menu ini justru harus ditolak.
    $restricted = ['pay.index', 'tax.index'];

    expect($statuses->except($restricted)->reject(fn (int $status) => $status === 200)->all())->toBe([])
        ->and($statuses->only($restricted)->all())->toBe(array_fill_keys($restricted, 403));
});
