<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\RoleVersion;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-RBAC: Draft -> Reviewed. Pereviu bukan orang yang terakhir mengubah versi itu (maker-checker). */
class ReviewRoleVersion
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly ApprovalEngine $approvals) {}

    /** @return RoleVersion|null null bila kunci idempotensi sudah dipakai (tidak ada efek kedua) */
    public function handle(User $actor, RoleVersion $version, string $key): ?RoleVersion
    {
        Gate::forUser($actor)->authorize('RBAC.review');

        $result = null;

        $this->once($key, function () use ($actor, $version, &$result) {
            $locked = RoleVersion::query()->lockForUpdate()->findOrFail($version->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['version' => __('rbac::rbac.errors.not_draft')]);
            }

            $this->approvals->approve($locked, $actor); // melempar SelfApprovalException bila pereviu = pengubah terakhir

            $locked->update(['status' => 'reviewed', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            $this->audit->record('rbac.role.version.reviewed', actor: $actor, object: $locked->role, critical: true, version: $locked->version);

            $result = $locked->fresh();
        });

        return $result;
    }
}
