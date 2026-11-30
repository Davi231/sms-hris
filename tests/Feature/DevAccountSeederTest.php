<?php

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Employee\Models\Employee;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use Database\Seeders\DevAccountSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\Support\AssignmentFixtures;
use Tests\Support\EmployeeFixtures;
use Tests\Support\ProjectFixtures;

it('creates one simple account per role that can sign in, and is safe to run again', function () {
    AssignmentFixtures::boot();
    $project = ProjectFixtures::active();
    $employee = EmployeeFixtures::active();

    $this->seed(DevAccountSeeder::class);
    $this->seed(DevAccountSeeder::class);

    $accounts = DevAccountSeeder::ACCOUNTS;
    $users = User::query()->whereIn('username', $accounts)->get()->keyBy('username');

    expect(array_keys($accounts))->toEqualCanonicalizing(array_keys(RoleMatrix::roles()))
        ->and($users)->toHaveCount(count($accounts))
        ->and($users->every(fn (User $user) => Hash::check('123', $user->password) && ! $user->must_change_password && ! str_contains(strtolower($user->username.' '.$user->name), 'uji')))->toBeTrue();

    foreach ($accounts as $role => $username) {
        $assignments = RoleAssignment::query()->where('user_id', $users[$username]->id)->where('status', 'active')->get();

        expect($assignments)->toHaveCount(1)->and($assignments[0]->role_id)->toBe(Role::query()->where('key', $role)->value('id'))
            ->and(Role::query()->where('key', $role)->sole()->currentVersion->status)->toBe('active');
    }

    expect(Employee::query()->find($employee->id)->user_id)->toBe($users['karyawan']->id)
        ->and($users['pelamar']->account_type)->toBe(AccountType::Applicant)
        ->and(RoleAssignment::query()->where('user_id', $users['klien']->id)->sole()->scopes()->sole()->only(['scope_type', 'scope_ref']))->toEqual(['scope_type' => 'project', 'scope_ref' => $project->id]);

    $this->post('/login', ['identity' => 'hr', 'password' => '123'])->assertRedirect();
    $this->assertAuthenticatedAs($users['hr']);
});

it('leaves an existing account with the same username untouched', function () {
    $real = User::factory()->create(['username' => 'hr', 'email' => 'orang.hr@contoh.test', 'password' => 'Rahasia-asli-123']);

    $this->seed(DevAccountSeeder::class);

    expect(Hash::check('Rahasia-asli-123', $real->fresh()->password))->toBeTrue()
        ->and(RoleAssignment::query()->where('user_id', $real->id)->exists())->toBeFalse();
});

it('refuses to run outside local and testing', function (string $environment) {
    $this->app->detectEnvironment(fn () => $environment);
    $before = User::query()->count();

    expect(fn () => app(DevAccountSeeder::class)->run())->toThrow(RuntimeException::class)
        ->and(User::query()->count())->toBe($before);
})->with(['production', 'staging']);

it('is not part of the default database seeder', function () {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))->not->toContain('DevAccountSeeder');
});
