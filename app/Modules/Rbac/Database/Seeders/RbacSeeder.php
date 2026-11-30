<?php

namespace App\Modules\Rbac\Database\Seeders;

use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Models\RoleVersionPermission;
use Illuminate\Database\Seeder;

/**
 * Data awal RBAC dari PRD bagian L (lihat RoleMatrix).
 * TODO-DEC-08: seluruh role/permission/field di sini sementara. Role dibuat sebagai versi 1
 * DRAFT; tidak ada hak yang berlaku sebelum direviu dan diaktifkan. Aman dijalankan berulang.
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        foreach (RoleMatrix::permissions() as $key) {
            [$module, $action] = explode('.', $key);

            Permission::updateOrCreate(['key' => $key], [
                'module' => $module,
                'action' => $action,
                'is_critical' => RoleMatrix::isCritical($key),
            ]);
        }

        foreach (RoleMatrix::roles() as $key => $definition) {
            $role = Role::firstOrCreate(['key' => $key], [
                'name' => $definition['name'],
                'description' => $definition['note'] ?? null,
                'requires_mfa' => $definition['mfa'],
                'scope_hint' => $definition['scope'],
            ]);

            $existing = $role->versions()->orderBy('version')->first();

            if ($existing !== null) {
                // Hanya draf seed yang belum disentuh manusia disinkronkan dengan matriks; selebihnya tidak ditimpa.
                if ($role->versions()->count() === 1 && $existing->status === 'draft' && $existing->note === RoleMatrix::SEED_NOTE && $existing->last_edited_by === null) {
                    $existing->permissions()->delete();
                    $existing->fields()->delete();
                    $this->fill($existing, $definition);
                }

                continue;
            }

            $version = RoleVersion::create([
                'role_id' => $role->id, 'version' => 1, 'status' => 'draft',
                'requires_mfa' => $definition['mfa'], 'note' => RoleMatrix::SEED_NOTE,
            ]);

            $this->fill($version, $definition);
        }

        // Permission usang (mis. AUTH.invite) dibuang bila tidak dirujuk versi role mana pun.
        Permission::query()
            ->whereNotIn('key', RoleMatrix::permissions())
            ->whereNotIn('key', RoleVersionPermission::query()->select('permission_key'))
            ->delete();
    }

    /** @param array{permissions: list<string>, fields: array<string, string>} $definition */
    private function fill(RoleVersion $version, array $definition): void
    {
        foreach ($definition['permissions'] as $permission) {
            $version->permissions()->create(['permission_key' => $permission]);
        }

        foreach ($definition['fields'] as $field => $level) {
            $version->fields()->create(['field_key' => $field, 'level' => $level]);
        }
    }
}
