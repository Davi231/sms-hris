<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Client\Models\Client;
use App\Modules\Employee\Models\Employee;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DevAccountSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/* Seeder demo di server: langsung jalan tanpa pengaturan .env; password tidak pernah lemah; data asli tidak tercampur. */

const SERVER_PASSWORD = 'Uji-Klien-2026!x';

beforeEach(function () {
    Carbon::setTestNow('2026-11-18 03:00:00');

    foreach (array_keys(config('filesystems.disks')) as $disk) {
        Storage::fake($disk);
    }
});

afterEach(fn () => Carbon::setTestNow());

function asServer(?string $password = null): void
{
    config(['hris.demo.password' => $password]);
    app()->detectEnvironment(fn () => 'production');
}

/** Jalankan seeder seperti di baris perintah server dan kembalikan keluarannya. */
function seedOnServer(string $seeder = DemoDataSeeder::class): string
{
    expect(Artisan::call('db:seed', ['--class' => $seeder, '--force' => true, '--no-interaction' => true]))->toBe(0);

    return Artisan::output();
}

function demoAccounts(): Collection
{
    return User::query()->whereIn('username', [...array_values(DevAccountSeeder::ACCOUNTS), 'karyawan2', 'karyawan7', 'pelamar4'])->get();
}

it('runs straight away on a freshly migrated server and prints the password it made', function () {
    asServer();
    $output = seedOnServer();
    expect(preg_match('/PASSWORD SEMUA AKUN DEMO: (\S+)/', $output, $found))->toBe(1);
    $password = $found[1];

    $again = seedOnServer(); // memperpanjang jadwal; password tidak berubah dan tidak dicetak ulang
    app()->detectEnvironment(fn () => 'testing'); // permintaan HTTP test tidak memakai CSRF
    $accounts = demoAccounts();

    expect($again)->not->toContain('PASSWORD SEMUA AKUN DEMO')->toContain('tidak berubah')
        ->and(mb_strlen($password))->toBeGreaterThanOrEqual(12)
        ->and($accounts->count())->toBeGreaterThan(24)
        ->and($accounts->every(fn (User $u) => Hash::check($password, $u->password) && ! Hash::check('123', $u->password)))->toBeTrue()
        ->and(User::query()->where('username', 'like', 'demo.%')->get()->every(fn (User $u) => ! $u->isActive()))->toBeTrue();

    $this->post('/login', ['identity' => 'karyawan', 'password' => $password])->assertRedirect();
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'srv-1', 'latitude' => '-6.1753924', 'longitude' => '106.8271528', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    expect(AttendanceRecord::query()->whereDate('work_date', '2026-11-18')->where('needs_review', false)->exists())->toBeTrue();
});

/* Permintaan pemilik proyek: di database demo, Super Admin membuka semua akses (matriks role asli tidak berubah, lihat SuperAdminMenuTest). */
it('lets the demo Super Admin open every menu, including salary and tax', function () {
    asServer(SERVER_PASSWORD);
    seedOnServer();
    $role = Role::query()->where('key', 'super_admin')->sole();
    $version = $role->current_version_id;
    seedOnServer(); // diulang: tidak membuat versi role baru
    app()->detectEnvironment(fn () => 'testing');

    expect($role->fresh()->current_version_id)->toBe($version)
        ->and($role->fresh()->currentVersion->permissionKeys())->toEqualCanonicalizing(Permission::query()->pluck('key')->all())
        ->and($role->fresh()->currentVersion->fields->pluck('level', 'field_key')->all())->toEqualCanonicalizing(array_fill_keys(array_keys(RoleMatrix::FIELDS), 'edit'));

    $this->post('/login', ['identity' => 'superadmin', 'password' => SERVER_PASSWORD])->assertRedirect(route('management.home'));
    $routes = collect(config('navigation.management'))->flatMap(fn (array $item) => collect($item['routes'] ?? [])->pluck(0))->push('pay.salaries', 'guide.index');
    $statuses = $routes->mapWithKeys(fn (string $name) => [$name => $this->get(route($name))->getStatusCode()]);

    expect($statuses->reject(fn (int $status) => $status === 200)->all())->toBe([]);
    $this->get(route('pay.index'))->assertSee(__('pay::pay.ui.new_period'));
    $this->get(route('ben.index'))->assertSee(__('ben::ben.ui.save_program'));
    $this->get('/guide')->assertSee(__('guide::management.payroll.title'))->assertSee(__('guide::management.tax.title'));
});

it('never uses a weak password on a server, and says so', function () {
    $this->seed(DatabaseSeeder::class);
    asServer('123');
    $output = seedOnServer();

    expect($output)->toContain('terlalu pendek')->toContain('PASSWORD SEMUA AKUN DEMO')
        ->and(demoAccounts()->contains(fn (User $u) => Hash::check('123', $u->password)))->toBeFalse();
});

it('uses a long DEMO_PASSWORD when one is set, without printing it', function () {
    $this->seed(DatabaseSeeder::class);
    asServer(SERVER_PASSWORD);
    $output = seedOnServer();

    expect($output)->not->toContain(SERVER_PASSWORD)->and(demoAccounts()->every(fn (User $u) => Hash::check(SERVER_PASSWORD, $u->password)))->toBeTrue();
});

it('refuses a database that already holds real data', function (string $what, string $seeder) {
    $this->seed(DatabaseSeeder::class);

    if ($what === 'account') {
        User::factory()->create(['email' => 'orang.asli@perusahaan.co.id']);
    } else {
        Employee::query()->create(['employee_number' => 'EMP-ASLI-1', 'full_name' => 'Orang Asli', 'status' => 'draft', 'created_by' => 1]);
    }

    asServer();
    $users = User::query()->count();
    $employees = Employee::query()->count();

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'data asli')
        ->and(User::query()->count())->toBe($users)->and(Employee::query()->count())->toBe($employees)->and(Client::query()->where('code', 'DEMO-CLI')->exists())->toBeFalse();
})->with(['account', 'employee'])->with([DemoDataSeeder::class, DevAccountSeeder::class]);

it('lets the role accounts be created alone on a server', function () {
    asServer();
    $output = seedOnServer(DevAccountSeeder::class);

    expect(preg_match('/superadmin\s*\|\s*(\S+)\s*\|/', $output, $found))->toBe(1)
        ->and(Hash::check($found[1], User::query()->where('username', 'superadmin')->sole()->password))->toBeTrue();
});

it('takes the site point from the environment file as well', function () {
    config(['hris.demo.latitude' => '-7.2574719', 'hris.demo.longitude' => '112.7520883']);
    asServer(SERVER_PASSWORD);
    seedOnServer();
    app()->detectEnvironment(fn () => 'testing');

    $this->post('/login', ['identity' => 'karyawan', 'password' => SERVER_PASSWORD]);
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'srv-2', 'latitude' => '-7.2574719', 'longitude' => '112.7520883', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    expect(AttendanceRecord::query()->whereDate('work_date', '2026-11-18')->where('needs_review', false)->exists())->toBeTrue();
});
