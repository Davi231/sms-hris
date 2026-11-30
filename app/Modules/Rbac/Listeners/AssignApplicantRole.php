<?php

namespace App\Modules\Rbac\Listeners;

use App\Modules\Auth\Enums\AccountType;
use App\Modules\Auth\Events\ApplicantRegistered;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Pelamar yang baru mendaftar otomatis memegang role Applicant (scope "own"). Penugasan sistem ini tidak
 * kritis. Bila role Applicant belum live (seed masih draft, TODO-DEC-08), pendaftaran tetap berhasil tanpa hak.
 */
class AssignApplicantRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(ApplicantRegistered $event): void
    {
        $user = $event->user;

        if ($user->account_type !== AccountType::Applicant) {
            return;
        }

        $role = Role::query()->where('key', 'applicant')->whereNull('revoked_at')->whereNotNull('current_version_id')->first();

        if ($role === null || RoleAssignment::query()->where('user_id', $user->id)->where('role_id', $role->id)->whereIn('status', ['active', 'pending_approval'])->exists()) {
            return;
        }

        DB::transaction(function () use ($user, $role) {
            $assignment = RoleAssignment::create([
                'user_id' => $user->id, 'role_id' => $role->id, 'effective_from' => BusinessDate::today(),
                'status' => 'active', 'granted_by' => null, 'reason' => 'Penugasan otomatis saat pendaftaran pelamar',
            ]);
            AssignmentScope::create(['assignment_id' => $assignment->id, 'scope_type' => 'own']);

            AccessChange::apply([$user->id], revokeSessions: false);
            $this->audit->record('rbac.assignment.created', actor: $user, object: $assignment, critical: true, metadata: ['role' => 'applicant', 'system' => true]);
        });
    }
}
