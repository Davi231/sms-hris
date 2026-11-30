<?php

namespace App\Modules\Manpower;

use App\Models\User;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Facades\Gate;

/** Membuat, mengubah, mengajukan, menautkan, dan membuat penggantian: MAN.manage ATAU MAN.submit pada scope permintaan. TODO-DEC-08 */
class ManpowerAccess
{
    public const WRITE = ['MAN.manage', 'MAN.submit'];

    public function __construct(private readonly AccessEvaluator $evaluator) {}

    public function canWrite(User $user, ManpowerRequest $request): bool
    {
        return collect(self::WRITE)->contains(fn (string $permission) => $this->evaluator->simulate($user, $permission, $request)->allowed);
    }

    /** Menolak (403 tanpa izin, 404 di luar scope) bila tidak satu pun izin tulis berlaku; penolakan tercatat di audit. */
    public function authorizeWrite(User $user, ManpowerRequest $request): void
    {
        $permission = collect(self::WRITE)->first(fn (string $p) => $this->evaluator->simulate($user, $p, $request)->allowed)
            ?? collect(self::WRITE)->first(fn (string $p) => $this->evaluator->grantsFor($user, $p) !== [])
            ?? self::WRITE[0];

        Gate::forUser($user)->authorize($permission, $request);
    }
}
