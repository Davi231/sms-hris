<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\AccessChange;
use App\Modules\Rbac\Support\RoleVersionWriter;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Tiga pelaku bantu (pembuat, penyetuju, keuangan) agar pemisahan tugas tetap berlaku saat data dibuat. Haknya hanya
 * hidup selama seeder berjalan: sesudahnya penugasan dicabut, role dicabut, dan akun dinonaktifkan.
 */
final class DemoActors
{
    private const ROLE = 'demo_seed';

    private const USERS = ['maker' => ['demo.pembuat', 'Data Demo (pembuat)'], 'checker' => ['demo.penyetuju', 'Data Demo (penyetuju)'], 'payer' => ['demo.keuangan', 'Data Demo (keuangan)']];

    public function __construct(private readonly DemoContext $demo) {}

    public function open(): void
    {
        $this->demo->at($this->demo->setupDay->toDateString(), '07:00');
        app(RbacSeeder::class)->run();

        $role = Role::query()->firstOrCreate(['key' => self::ROLE], ['name' => 'Data demo (seeder)', 'description' => 'Hanya dipakai DemoDataSeeder; dicabut sesudah selesai.', 'requires_mfa' => false, 'scope_hint' => 'company']);
        $version = RoleVersion::create(['role_id' => $role->id, 'version' => 1 + (int) RoleVersion::query()->where('role_id', $role->id)->max('version'), 'status' => 'draft', 'requires_mfa' => false, 'note' => 'DEV: hak sementara untuk membuat data demo.']);
        app(RoleVersionWriter::class)->write($version, Permission::query()->pluck('key')->all(), array_fill_keys(array_keys(RoleMatrix::FIELDS), 'edit'));
        RoleVersion::query()->where('role_id', $role->id)->where('status', 'active')->get()->each->update(['status' => 'superseded']);
        $version->update(['status' => 'active', 'activated_at' => now()]);
        $role->forceFill(['current_version_id' => $version->id, 'revoked_at' => null])->save();

        foreach (self::USERS as $slot => [$username, $name]) {
            $user = User::query()->where('username', $username)->first() ?? new User;
            $user->forceFill([
                'name' => $name, 'username' => $username, 'email' => $username.'@sms-hris.test', 'password' => Hash::make(Str::password(32)),
                'status' => UserStatus::Active, 'must_change_password' => false, 'status_changed_at' => now(),
            ])->save();

            $assignment = RoleAssignment::create(['user_id' => $user->id, 'role_id' => $role->id, 'effective_from' => $this->demo->setupDay->toDateString(), 'status' => 'active', 'reason' => 'DemoDataSeeder']);
            AssignmentScope::create(['assignment_id' => $assignment->id, 'scope_type' => 'company']);
            $this->demo->{$slot} = $user->fresh();
        }

        AccessChange::apply($this->ids(), revokeSessions: false);

        foreach (array_keys(self::USERS) as $slot) {
            $this->demo->{$slot} = $this->demo->{$slot}->fresh();
        }

        app(AuditLogger::class)->record('rbac.assignment.created', object: $role, critical: true, metadata: ['role' => self::ROLE, 'users' => $this->ids(), 'channel' => 'console', 'second_review' => 'skipped']);
    }

    public function close(): void
    {
        $this->demo->now();
        $role = Role::query()->where('key', self::ROLE)->sole();
        RoleAssignment::query()->where('role_id', $role->id)->where('status', 'active')->get()->each->update(['status' => 'revoked', 'revoked_at' => now()]);
        $role->update(['revoked_at' => now()]);

        foreach (User::query()->whereIn('id', $this->ids())->get() as $user) {
            $user->forceFill(['status' => UserStatus::Inactive, 'password' => Hash::make(Str::password(32)), 'remember_token' => null, 'status_changed_at' => now()])->save();
        }

        AccessChange::apply($this->ids());
        app(AuditLogger::class)->record('rbac.role.revoked', object: $role, critical: true, metadata: ['channel' => 'console']);
    }

    /** @return list<int> */
    private function ids(): array
    {
        return User::query()->whereIn('username', array_column(self::USERS, 0))->pluck('id')->all();
    }
}
