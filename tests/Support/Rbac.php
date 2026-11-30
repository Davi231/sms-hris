<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\MfaContext;
use App\Support\Scope\NullSubordinateResolver;
use App\Support\Scope\SubordinateResolver;
use App\Support\Time\BusinessDate;

/** Pembuat data uji RBAC langsung lewat model (tanpa Action), untuk menguji evaluator terpisah. */
final class Rbac
{
    /** @param list<string> $permissions  @param array<string, string> $fields field => level */
    public static function role(string $key, array $permissions = [], array $fields = [], bool $mfa = false): Role
    {
        $role = Role::create(['key' => $key, 'name' => $key, 'requires_mfa' => $mfa]);
        $version = RoleVersion::create(['role_id' => $role->id, 'version' => 1, 'status' => 'active', 'requires_mfa' => $mfa, 'activated_at' => now()]);

        foreach ($permissions as $permission) {
            $version->permissions()->create(['permission_key' => $permission]);
        }
        foreach ($fields as $field => $level) {
            $version->fields()->create(['field_key' => $field, 'level' => $level]);
        }

        $role->update(['current_version_id' => $version->id]);

        return $role->fresh();
    }

    /**
     * @param  list<array>  $scopes  ['company'] | ['site', 9] | ['own'] | ['resource', 'vacancy', 4]
     */
    public static function grant(User $user, Role $role, array $scopes = [['company']], ?string $from = null, ?string $to = null, string $status = 'active', ?int $grantedBy = null): RoleAssignment
    {
        $assignment = RoleAssignment::create([
            'user_id' => $user->id, 'role_id' => $role->id,
            'effective_from' => $from ?? BusinessDate::now()->subDay()->toDateString(), 'effective_to' => $to,
            'status' => $status, 'granted_by' => $grantedBy,
        ]);

        foreach ($scopes as $scope) {
            AssignmentScope::create([
                'assignment_id' => $assignment->id,
                'scope_type' => $scope[0],
                'resource_type' => $scope[0] === 'resource' ? $scope[1] : null,
                'scope_ref' => $scope[0] === 'resource' ? ($scope[2] ?? null) : ($scope[1] ?? null),
            ]);
        }

        return $assignment;
    }

    /** Role bawaan hasil RbacSeeder dalam keadaan aktif (khusus test; di aplikasi aktivasi memerlukan reviu orang kedua). */
    public static function seeded(string $key): Role
    {
        $role = Role::query()->where('key', $key)->sole();
        $version = RoleVersion::query()->where('role_id', $role->id)->orderByDesc('version')->firstOrFail();
        $version->update(['status' => 'active', 'activated_at' => now()]);
        $role->update(['current_version_id' => $version->id]);

        return $role->fresh();
    }

    public static function evaluator(bool $mfaVerified = true, ?SubordinateResolver $subordinates = null): AccessEvaluator
    {
        $mfa = new class($mfaVerified) implements MfaContext
        {
            public function __construct(private bool $verified) {}

            public function verified(User $user): bool
            {
                return $this->verified;
            }
        };

        return new AccessEvaluator($subordinates ?? new NullSubordinateResolver, $mfa, app(AuditLogger::class), app(Parameters::class));
    }
}
