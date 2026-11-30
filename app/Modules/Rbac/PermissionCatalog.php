<?php

namespace App\Modules\Rbac;

use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Permission;

/** Katalog permission dan field yang sah (dari matriks PRD L; TODO-DEC-08). */
class PermissionCatalog
{
    /** @return list<string> */
    public function keys(): array
    {
        return Permission::query()->orderBy('key')->pluck('key')->all();
    }

    /** @return array<string, string> kunci field => nama */
    public function fields(): array
    {
        return RoleMatrix::FIELDS;
    }

    public function sync(): void
    {
        foreach (RoleMatrix::permissions() as $key) {
            [$module, $action] = explode('.', $key);

            Permission::updateOrCreate(['key' => $key], ['module' => $module, 'action' => $action, 'is_critical' => RoleMatrix::isCritical($key)]);
        }
    }
}
