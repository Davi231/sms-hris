<?php

namespace App\Modules\Approval;

use App\Models\User;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Collection;

/** Pengguna yang berhak memutuskan sebuah slot: pemegang permission yang lolos evaluator (aktif, scope, self-approval). */
class ApproverDirectory
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @return Collection<int, User> */
    public function eligible(string $permission, object $object): Collection
    {
        $candidateIds = RoleAssignment::query()
            ->where('status', 'active')->effectiveOn(BusinessDate::now())
            ->whereHas('role', fn ($r) => $r->whereNull('revoked_at')->whereHas('currentVersion', fn ($v) => $v->where('status', 'active')
                ->whereHas('permissions', fn ($p) => $p->where('permission_key', $permission))))
            ->select('user_id');

        return User::query()->whereIn('id', $candidateIds)->get()
            ->filter(fn (User $user) => $this->evaluator->simulate($user, $permission, $object, null, ['ignore_mfa' => true])->allowed)->values();
    }
}
