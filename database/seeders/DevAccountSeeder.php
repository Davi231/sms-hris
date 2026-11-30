<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Database\Seeders\Demo\DemoGate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * KHUSUS DEV DAN SERVER DEMO: satu akun per role dengan username sederhana, untuk mencoba semua portal.
 * Jalankan sendiri, tidak ikut `db:seed` biasa:
 *
 *   php artisan db:seed --class=DevAccountSeeder
 *
 * Password dan syarat database diatur DemoGate (di local "123"; di server acak, dan hanya pada database tanpa data
 * asli). Role diaktifkan tanpa reviu orang kedua (DEC-08). Aman dijalankan berulang: akun yang sudah ada tidak
 * direset, dan akun lain yang kebetulan memakai username yang sama tidak disentuh. Role yang sudah aktif tidak diubah.
 */
class DevAccountSeeder extends Seeder
{
    /** Kunci role => username. */
    public const ACCOUNTS = [
        'super_admin' => 'superadmin',
        'management' => 'manajemen',
        'hr_general' => 'hr',
        'hr_manager' => 'hrmanager',
        'recruitment_staff' => 'rekrutmen',
        'recruitment_manager' => 'rekrutmenmanager',
        'payroll_staff' => 'payroll',
        'payroll_manager' => 'payrollmanager',
        'tax_staff' => 'pajak',
        'finance' => 'finance',
        'compensation_benefit' => 'benefit',
        'operations_manager' => 'operasional',
        'area_coordinator' => 'koordinator',
        'site_supervisor' => 'supervisor',
        'attendance_admin' => 'absensi',
        'performance_admin' => 'kinerja',
        'helpdesk_staff' => 'helpdesk',
        'it_support' => 'itsupport',
        'general_affairs' => 'ga',
        'auditor' => 'auditor',
        'employee' => 'karyawan',
        'applicant' => 'pelamar',
        'client_pic' => 'klien',
    ];

    private const REASON = 'Akun dev dari DevAccountSeeder.';

    /** Karyawan yang diutamakan untuk akun `karyawan` (diisi DemoDataSeeder). */
    public ?int $employeeId = null;

    /** Dipanggil DemoDataSeeder: database sudah diperiksa, dan proyek untuk akun klien dibuat sesudahnya. */
    public bool $withinDemo = false;

    /** Ada akun baru pada jalan ini; hanya saat itu password boleh ditampilkan. */
    private bool $created = false;

    public function run(): void
    {
        if (! $this->withinDemo) {
            DemoGate::assertDisposableDatabase();
        }

        app(RbacSeeder::class)->run();

        DB::transaction(function () {
            $changed = [];

            foreach (self::ACCOUNTS as $key => $username) {
                $user = $this->ensure($username, $key, $changed);

                if ($user !== null && $key === 'employee') {
                    $this->linkEmployee($user);
                }
            }

            AccessChange::apply($changed);
        });

        if (DemoGate::configuredTooShort()) {
            $this->command?->warn('DEMO_PASSWORD terlalu pendek (minimal '.DemoGate::MIN_LENGTH.' karakter); dipakai password acak.');
        }

        $password = $this->created ? DemoGate::shown() : '(tidak berubah)';
        $this->command?->table(['Role', 'Username', 'Password'], collect(self::ACCOUNTS)->map(fn ($username, $key) => [RoleMatrix::roles()[$key]['name'], $username, $password])->values()->all());
        $this->command?->warn('Hanya untuk dev atau server demo. Buang database ini sebelum sistem dipakai sungguhan.');
    }

    /** Akun dev tambahan (mis. karyawan2) dengan pola yang sama. Null bila username/email milik akun lain. */
    public function accountFor(string $username, string $key, string $name): ?User
    {
        return DB::transaction(function () use ($username, $key, $name) {
            $changed = [];
            $user = $this->ensure($username, $key, $changed, $name);
            AccessChange::apply($changed);

            return $user?->fresh();
        });
    }

    /** Akun, role aktif, dan satu penugasan. @param list<int> $changed pengguna yang haknya berubah (diisi) */
    private function ensure(string $username, string $key, array &$changed, ?string $name = null): ?User
    {
        $role = Role::query()->where('key', $key)->whereNull('revoked_at')->lockForUpdate()->first();

        if ($role === null) {
            $this->command?->warn("{$username}: role {$key} dicabut; dilewati.");

            return null;
        }

        $user = $this->account($username, $key, $name ?? RoleMatrix::roles()[$key]['name']);

        if ($user === null) {
            $this->command?->warn("{$username}: username atau email sudah dipakai akun lain; tidak diubah.");

            return null;
        }

        $changed = [...$changed, ...$this->activate($role)];

        if ($this->assign($user, $role, $key)) {
            $changed[] = $user->id;
        }

        return $user;
    }

    /** Akun baru, atau akun buatan seeder ini sebelumnya. Null bila username/email milik akun lain. */
    private function account(string $username, string $key, string $name): ?User
    {
        $email = $username.DemoGate::DOMAIN;
        $matches = User::withTrashed()->whereRaw('lower(username) = ?', [$username])->orWhereRaw('lower(email) = ?', [$email])->get();

        if ($matches->isNotEmpty()) {
            $user = $matches->first();

            return $matches->count() === 1 && ! $user->trashed() && $user->username === $username && $user->email === $email ? $user : null;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => DemoGate::password()]); // di-hash oleh cast 'hashed'
        $user->forceFill([
            'username' => $username, 'status' => UserStatus::Active, 'must_change_password' => false, 'status_changed_at' => now(),
            'account_type' => $key === 'applicant' ? AccountType::Applicant : AccountType::Staff,
        ])->save();

        $this->created = true;
        app(AuditLogger::class)->record('auth.account.created', object: $user, critical: true, metadata: ['channel' => 'console', 'reason' => self::REASON]);

        return $user;
    }

    /** Role yang belum punya versi aktif diaktifkan dari versi terbarunya. @return list<int> pemegang role yang haknya berubah */
    private function activate(Role $role): array
    {
        if ($role->currentVersion?->getAttribute('status') === 'active') {
            return [];
        }

        $version = RoleVersion::query()->where('role_id', $role->id)->orderByDesc('version')->firstOrFail();
        $version->update(['status' => 'active', 'activated_at' => now(), 'note' => 'DEV: diaktifkan lewat DevAccountSeeder tanpa reviu orang kedua (DEC-08).']);
        $role->update(['current_version_id' => $version->id]);
        $role->unsetRelation('currentVersion');

        app(AuditLogger::class)->record('rbac.role.version.activated', object: $role, critical: true, version: $version->version, metadata: ['channel' => 'console', 'second_review' => 'skipped', 'reason' => self::REASON]);

        return AccessChange::holders($role);
    }

    private function assign(User $user, Role $role, string $key): bool
    {
        if (RoleAssignment::query()->where('user_id', $user->id)->where('role_id', $role->id)->whereIn('status', ['active', 'pending_approval'])->exists()) {
            return false;
        }

        [$scope, $ref] = match ($key) {
            'employee', 'applicant' => ['own', null],
            'client_pic' => ['project', Project::query()->where('status', 'active')->orderBy('id')->value('id')],
            default => ['company', null],
        };

        if ($scope === 'project' && $ref === null) {
            if (! $this->withinDemo) {
                $this->command?->warn("{$user->username}: belum ada proyek aktif, jadi belum diberi akses. Jalankan seeder lagi setelah proyek dibuat.");
            }

            return false;
        }

        $assignment = RoleAssignment::create(['user_id' => $user->id, 'role_id' => $role->id, 'effective_from' => BusinessDate::today(), 'status' => 'active', 'reason' => self::REASON]);
        AssignmentScope::create(['assignment_id' => $assignment->id, 'scope_type' => $scope, 'scope_ref' => $ref]);

        app(AuditLogger::class)->record('rbac.assignment.created', object: $assignment, critical: true, metadata: ['role' => $key, 'scope' => $scope, 'channel' => 'console', 'second_review' => 'skipped', 'reason' => self::REASON]);

        return true;
    }

    /** Portal Employee butuh data karyawan: hubungkan ke karyawan aktif pertama yang belum punya akun. */
    private function linkEmployee(User $user): void
    {
        if (Employee::query()->where('user_id', $user->id)->exists()) {
            return;
        }

        $free = Employee::query()->whereNull('user_id')->where('status', 'active')->orderBy('id');
        $employee = (clone $free)->whereKey($this->employeeId)->first() ?? $free->first();

        if ($employee === null) {
            $this->command?->warn("{$user->username}: belum ada karyawan aktif tanpa akun. Buat dan aktifkan karyawan, lalu jalankan seeder lagi.");

            return;
        }

        $employee->update(['user_id' => $user->id]);
        app(AuditLogger::class)->record('employee.account.linked', actor: null, object: $employee, critical: true, metadata: ['channel' => 'console', 'reason' => self::REASON]);
        $this->command?->info("{$user->username} terhubung ke karyawan {$employee->employee_number}.");
    }
}
