<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\RoleVersionWriter;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * RBAC-001: menyimpan perubahan hak role. Perubahan SELALU berupa versi Draft: bila versi terakhir
 * sudah aktif/digantikan, dibuat versi baru; versi yang sedang direviu kembali ke Draft (reviu tidak bisa dilewati).
 * Versi aktif tetap berlaku sampai versi baru direviu dan diaktifkan.
 */
class SaveRoleDraft
{
    public function __construct(private readonly AuditLogger $audit, private readonly RoleVersionWriter $writer) {}

    /**
     * @param  list<string>  $permissions
     * @param  array<string, string>  $fields
     */
    public function handle(User $actor, Role $role, array $permissions, array $fields, bool $requiresMfa, ?string $note): RoleVersion
    {
        Gate::forUser($actor)->authorize('RBAC.update');
        $this->writer->validate($permissions, $fields);

        return DB::transaction(function () use ($actor, $role, $permissions, $fields, $requiresMfa, $note) {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);
            $latest = RoleVersion::query()->where('role_id', $role->id)->orderByDesc('version')->first();

            if ($latest !== null && in_array($latest->status, ['draft', 'reviewed'], true)) {
                $version = $latest;
                $version->update(['status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null, 'requires_mfa' => $requiresMfa, 'note' => $note, 'last_edited_by' => $actor->id]);
            } else {
                $version = RoleVersion::create([
                    'role_id' => $role->id, 'version' => ($latest?->version ?? 0) + 1, 'status' => 'draft', 'requires_mfa' => $requiresMfa,
                    'note' => $note, 'created_by' => $actor->id, 'last_edited_by' => $actor->id,
                ]);
            }

            $this->writer->write($version, $permissions, $fields);

            $this->audit->record('rbac.role.version.saved', actor: $actor, object: $role, critical: true, version: $version->version,
                metadata: ['permissions' => array_values($permissions), 'fields' => $fields, 'requires_mfa' => $requiresMfa]);

            return $version->fresh();
        });
    }
}
