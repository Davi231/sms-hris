<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\PermissionCatalog;
use App\Modules\Rbac\Support\RoleVersionWriter;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** RBAC-001: membuat role baru sebagai versi 1 berstatus Draft (belum memberi hak apa pun). */
class CreateRole
{
    public function __construct(private readonly AuditLogger $audit, private readonly PermissionCatalog $catalog, private readonly RoleVersionWriter $writer) {}

    /**
     * @param  list<string>  $permissions
     * @param  array<string, string>  $fields  field => view|edit
     */
    public function handle(User $actor, string $key, string $name, ?string $description, bool $requiresMfa, ?string $scopeHint, array $permissions, array $fields): Role
    {
        Gate::forUser($actor)->authorize('RBAC.create');

        if (! preg_match('/^[a-z][a-z0-9_]{2,59}$/', $key)) {
            throw ValidationException::withMessages(['key' => __('rbac::rbac.errors.key_format')]);
        }

        if (Role::withTrashed()->where('key', $key)->exists()) {
            throw ValidationException::withMessages(['key' => __('rbac::rbac.errors.key_taken')]);
        }

        if (trim($name) === '') {
            throw ValidationException::withMessages(['name' => __('rbac::rbac.errors.name_required')]);
        }

        $this->writer->validate($permissions, $fields);

        return DB::transaction(function () use ($actor, $key, $name, $description, $requiresMfa, $scopeHint, $permissions, $fields) {
            $role = Role::create([
                'key' => $key, 'name' => $name, 'description' => $description, 'requires_mfa' => $requiresMfa,
                'scope_hint' => $scopeHint, 'created_by' => $actor->id,
            ]);

            $version = RoleVersion::create([
                'role_id' => $role->id, 'version' => 1, 'status' => 'draft', 'requires_mfa' => $requiresMfa,
                'created_by' => $actor->id, 'last_edited_by' => $actor->id,
            ]);
            $this->writer->write($version, $permissions, $fields);

            $this->audit->record('rbac.role.created', actor: $actor, object: $role, critical: true, version: 1,
                metadata: ['key' => $key, 'permissions' => array_values($permissions), 'fields' => $fields]);

            return $role;
        });
    }
}
