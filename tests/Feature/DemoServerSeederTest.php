<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Client\Models\Client;
use App\Modules\Employee\Models\Employee;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DevAccountSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/* Seeder demo di server online: hanya bila DEMO_SERVER dinyalakan, password kuat, dan database belum berisi data asli. */

const SERVER_PASSWORD = 'Uji-Klien-2026!x';

beforeEach(function () {
    Carbon::setTestNow('2026-11-18 03:00:00');

    foreach (array_keys(config('filesystems.disks')) as $disk) {
        Storage::fake($disk);
    }

    $this->seed(DatabaseSeeder::class);
});

afterEach(fn () => Carbon::setTestNow());

function asServer(bool $enabled = true, ?string $password = SERVER_PASSWORD): void
{
    config(['hris.demo.server' => $enabled, 'hris.demo.password' => $password]);
    app()->detectEnvironment(fn () => 'production');
}

it('refuses on a server that has not been marked as a demo server', function (string $seeder) {
    asServer(enabled: false);
    $users = User::query()->count();

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'DEMO_SERVER')->and(User::query()->count())->toBe($users);
})->with([DemoDataSeeder::class, DevAccountSeeder::class]);

it('refuses a missing or weak password on a server', function (?string $password, string $seeder) {
    asServer(password: $password);
    $users = User::query()->count();

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'DEMO_PASSWORD')->and(User::query()->count())->toBe($users);
})->with([null, '', '123', 'pendek12345'])->with([DemoDataSeeder::class, DevAccountSeeder::class]);

it('refuses a database that already holds real data', function (string $what, string $seeder) {
    if ($what === 'account') {
        User::factory()->create(['email' => 'orang.asli@perusahaan.co.id']);
    } else {
        Employee::query()->create(['employee_number' => 'EMP-ASLI-1', 'full_name' => 'Orang Asli', 'status' => 'draft', 'created_by' => 1]);
    }

    asServer();
    $users = User::query()->count();
    $employees = Employee::query()->count();

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class)
        ->and(User::query()->count())->toBe($users)->and(Employee::query()->count())->toBe($employees)->and(Client::query()->where('code', 'DEMO-CLI')->exists())->toBeFalse();
})->with(['account', 'employee'])->with([DemoDataSeeder::class, DevAccountSeeder::class]);

it('fills a fresh demo server with the strong password, can be run again, and allows clock in', function () {
    asServer();
    app(DemoDataSeeder::class)->run();
    app(DemoDataSeeder::class)->run(); // memperpanjang jadwal
    app()->detectEnvironment(fn () => 'testing'); // permintaan HTTP test tidak memakai CSRF

    $accounts = User::query()->whereIn('username', [...array_values(DevAccountSeeder::ACCOUNTS), 'karyawan2', 'karyawan7', 'pelamar4'])->get();

    expect($accounts->count())->toBeGreaterThan(24)
        ->and($accounts->every(fn (User $u) => Hash::check(SERVER_PASSWORD, $u->password) && ! Hash::check('123', $u->password)))->toBeTrue()
        ->and(User::query()->where('username', 'like', 'demo.%')->get()->every(fn (User $u) => ! $u->isActive()))->toBeTrue();

    $this->post('/login', ['identity' => 'karyawan', 'password' => SERVER_PASSWORD])->assertRedirect();
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'srv-1', 'latitude' => '-6.1753924', 'longitude' => '106.8271528', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    expect(AttendanceRecord::query()->whereDate('work_date', '2026-11-18')->where('needs_review', false)->exists())->toBeTrue();
});

it('lets the role accounts be created alone on a fresh demo server', function () {
    asServer();
    app(DevAccountSeeder::class)->run();

    expect(User::query()->where('username', 'hr')->sole()->password)->not->toBeEmpty()
        ->and(Hash::check(SERVER_PASSWORD, User::query()->where('username', 'superadmin')->sole()->password))->toBeTrue();
});

it('takes the site point from the environment file as well', function () {
    config(['hris.demo.latitude' => '-7.2574719', 'hris.demo.longitude' => '112.7520883']);
    asServer();
    app(DemoDataSeeder::class)->run();
    app()->detectEnvironment(fn () => 'testing');

    $this->post('/login', ['identity' => 'karyawan', 'password' => SERVER_PASSWORD]);
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'srv-2', 'latitude' => '-7.2574719', 'longitude' => '112.7520883', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    expect(AttendanceRecord::query()->whereDate('work_date', '2026-11-18')->where('needs_review', false)->exists())->toBeTrue();
});
