<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/**
 * Izin SHF (matriks PRD bagian L): jadwal diubah oleh manage, edit, atau correct; template, pola, dan libur oleh configure atau manage; impor oleh
 * import atau manage; terbit hanya publish; koreksi disahkan review. TODO-DEC-08
 */
class ShiftAccess
{
    public const WRITE = ['SHF.manage', 'SHF.edit', 'SHF.correct'];

    public const CONFIGURE = ['SHF.configure', 'SHF.manage'];

    public const IMPORT = ['SHF.import', 'SHF.manage'];

    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @param list<string> $permissions */
    public function allowsAny(User $user, array $permissions, ScopedResource $object): bool
    {
        return collect($permissions)->contains(fn (string $permission) => $this->evaluator->simulate($user, $permission, $object)->allowed);
    }

    /** Menolak (403 tanpa izin, 404 di luar scope) bila tidak satu pun izin berlaku; penolakan tercatat di audit. @param list<string> $permissions */
    public function authorizeAny(User $user, array $permissions, ScopedResource $object): void
    {
        $permission = collect($permissions)->first(fn (string $p) => $this->evaluator->simulate($user, $p, $object)->allowed)
            ?? collect($permissions)->first(fn (string $p) => $this->evaluator->grantsFor($user, $p) !== [])
            ?? $permissions[0];

        Gate::forUser($user)->authorize($permission, $object);
    }

    /** Sasaran master (template, pola, libur): site tertentu, atau seluruh perusahaan bila null. */
    public function siteSubject(?int $siteId): ScopedResource
    {
        $region = $siteId ? Site::query()->whereKey($siteId)->value('region_id') : null;

        return new SimulatedResource($siteId ? ['site' => [$siteId], 'region' => $region ? [(int) $region] : []] : []);
    }
}
