<?php

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Support\Facades\Hash;

it('creates the admin from config with a hashed password', function () {
    config(['hris.seed_admin' => ['name' => 'Admin Uji', 'email' => 'admin@uji.test', 'password' => 'rahasia-uji-123']]);

    $this->seed(AdminUserSeeder::class);

    $admin = User::where('email', 'admin@uji.test')->sole();

    expect($admin->name)->toBe('Admin Uji')
        ->and($admin->password)->not->toBe('rahasia-uji-123')
        ->and(Hash::check('rahasia-uji-123', $admin->password))->toBeTrue()
        ->and($admin->status->value)->toBe('active');
});

it('generates a random password when none is configured outside production', function () {
    config(['hris.seed_admin' => ['name' => 'Admin', 'email' => 'acak@uji.test', 'password' => null]]);

    $this->seed(AdminUserSeeder::class);

    expect(User::where('email', 'acak@uji.test')->sole()->password)->not->toBeEmpty();
});

it('refuses to seed without a password in production', function () {
    config(['hris.seed_admin' => ['name' => 'Admin', 'email' => 'prod@uji.test', 'password' => null]]);
    app()->detectEnvironment(fn () => 'production');

    // Dipanggil langsung: `db:seed` sendiri meminta konfirmasi di production.
    expect(fn () => (new AdminUserSeeder)->run())->toThrow(RuntimeException::class);
    expect(User::where('email', 'prod@uji.test')->exists())->toBeFalse();
});

it('is idempotent and never resets an existing password', function () {
    config(['hris.seed_admin' => ['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => 'pertama-123456']]);
    $this->seed(AdminUserSeeder::class);

    config(['hris.seed_admin.password' => 'kedua-123456']);
    $this->seed(AdminUserSeeder::class);

    $admin = User::where('email', 'admin@uji.test')->sole();

    expect(User::count())->toBe(1)
        ->and(Hash::check('pertama-123456', $admin->password))->toBeTrue();
});
