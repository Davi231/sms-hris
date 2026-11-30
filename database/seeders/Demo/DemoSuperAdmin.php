<?php

namespace Database\Seeders\Demo;

use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\AccessChange;
use App\Modules\Rbac\Support\RoleVersionWriter;
use App\Support\Audit\AuditLogger;

/**
 * HANYA database demo (dipanggil DemoDataSeeder): Super Admin diberi semua izin dan semua field, termasuk gaji, pajak,
 * rekening, dan tiket rahasia. Permintaan pemilik proyek 2026-11-30; menyimpang dari aturan 12 CLAUDE.md, yang tetap
 * berlaku untuk instalasi biasa (matriks role tidak diubah). Pemisahan tugas tetap berlaku.
 */
final class DemoSuperAdmin
{
    public function grant(): bool
    {
        $role = Role::query()->where('key', 'super_admin')->whereNull('revoked_at')->lockForUpdate()->first();

        if ($role === null) {
            return false;
        }

        $current = $role->currentVersion;
        $permissions = Permission::query()->orderBy('key')->pluck('key')->all();
        $fields = array_fill_keys(array_keys(RoleMatrix::FIELDS), 'edit');

        if ($current?->getAttribute('status') === 'active' && array_diff($permissions, $current->permissionKeys()) === []
            && array_diff_assoc($fields, $current->fields()->pluck('level', 'field_key')->all()) === []) {
            return false;
        }

        $version = RoleVersion::create([
            'role_id' => $role->id, 'version' => 1 + (int) RoleVersion::query()->where('role_id', $role->id)->max('version'), 'status' => 'draft',
            'requires_mfa' => $role->requires_mfa, 'note' => 'DEMO: semua izin dan field atas permintaan pemilik proyek; tanpa reviu orang kedua (DEC-08).',
        ]);
        app(RoleVersionWriter::class)->write($version, $permissions, $fields);
        RoleVersion::query()->where('role_id', $role->id)->where('status', 'active')->get()->each->update(['status' => 'superseded']);
        $version->update(['status' => 'active', 'activated_at' => now()]);
        $role->update(['current_version_id' => $version->id]);

        AccessChange::apply(AccessChange::holders($role)); // sesi pemegang dikeluarkan; masuk lagi untuk hak barunya
        app(AuditLogger::class)->record('rbac.role.version.activated', object: $role, critical: true, version: $version->version,
            metadata: ['channel' => 'console', 'second_review' => 'skipped', 'reason' => 'Super Admin database demo membuka semua akses']);

        return true;
    }
}
