<?php

namespace App\Modules\Rbac\Support;

use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\PermissionCatalog;
use Illuminate\Validation\ValidationException;

/** Validasi dan penulisan isi versi role (permission + field). */
class RoleVersionWriter
{
    public function __construct(private readonly PermissionCatalog $catalog) {}

    /**
     * @param  list<string>  $permissions
     * @param  array<string, string>  $fields
     */
    public function validate(array $permissions, array $fields): void
    {
        $known = Permission::query()->whereIn('key', $permissions)->pluck('key')->all();
        $unknown = array_values(array_diff($permissions, $known));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['permissions' => __('rbac::rbac.errors.unknown_permission', ['keys' => implode(', ', $unknown)])]);
        }

        foreach ($fields as $field => $level) {
            if (! array_key_exists($field, $this->catalog->fields()) || ! in_array($level, ['view', 'edit'], true)) {
                throw ValidationException::withMessages(['fields' => __('rbac::rbac.errors.unknown_field', ['field' => $field])]);
            }
        }
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, string>  $fields
     */
    public function write(RoleVersion $version, array $permissions, array $fields): void
    {
        $version->permissions()->delete();
        $version->fields()->delete();

        foreach (array_values(array_unique($permissions)) as $permission) {
            $version->permissions()->create(['permission_key' => $permission]);
        }

        foreach ($fields as $field => $level) {
            $version->fields()->create(['field_key' => $field, 'level' => $level]);
        }
    }
}
