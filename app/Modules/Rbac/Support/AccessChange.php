<?php

namespace App\Modules\Rbac\Support;

use App\Models\User;
use App\Modules\Auth\Actions\SessionRevoker;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use Illuminate\Support\Facades\DB;

/** Efek samping perubahan hak: hak dievaluasi ulang pada request berikutnya dan sesi terdampak dicabut (EX-RBAC). */
final class AccessChange
{
    /** @param iterable<int>|array<int> $userIds */
    public static function apply(iterable $userIds, bool $revokeSessions = true): void
    {
        $ids = collect($userIds)->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $columns = ['permission_version' => DB::raw('permission_version + 1')];
        if ($revokeSessions) {
            $columns['session_epoch'] = DB::raw('session_epoch + 1');
        }

        User::query()->whereIn('id', $ids)->update($columns);

        if ($revokeSessions) {
            User::query()->whereIn('id', $ids)->get()->each(fn (User $user) => SessionRevoker::forUser($user));
        }
    }

    /** @return list<int> user yang memegang (atau menunggu persetujuan) role ini */
    public static function holders(Role $role): array
    {
        return RoleAssignment::query()->where('role_id', $role->id)->whereIn('status', ['active', 'pending_approval'])->pluck('user_id')->unique()->values()->all();
    }

    /** Penugasan role ini kritis (butuh orang kedua) bila ada permission kritis atau grant field sensitif. TODO-DEC-08. */
    public static function isCritical(RoleVersion $version): bool
    {
        return $version->fields()->exists()
            || Permission::query()->whereIn('key', $version->permissions()->pluck('permission_key'))->where('is_critical', true)->exists();
    }
}
