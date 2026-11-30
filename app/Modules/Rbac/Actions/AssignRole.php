<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\UserStatus;
use App\Modules\Config\Parameters;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeCoverage;
use App\Support\Scope\ScopeType;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * RBAC-002: menugaskan role dengan scope SENDIRI dan tanggal efektif.
 *
 * Aturan eskalasi (PRD L, "grant tidak boleh melampaui kewenangan pemberi"):
 *  - perlu RBAC.assign;
 *  - tidak boleh menugaskan ke diri sendiri;
 *  - scope yang diberikan harus tercakup oleh SATU penugasan RBAC.assign milik pemberi;
 *  - role dengan permission kritis atau grant field menunggu persetujuan orang kedua (RBAC.approve).
 * Catatan tafsir: kewenangan pemberi = RBAC.assign + cakupan scope, BUKAN harus memegang semua permission
 * role itu (Super Admin tidak memegang permission payroll tetapi boleh menugaskan role payroll, dengan persetujuan kedua).
 */
class AssignRole
{
    use Idempotent;

    public function __construct(
        private readonly AccessEvaluator $evaluator,
        private readonly AuditLogger $audit,
        private readonly Parameters $parameters,
    ) {}

    /**
     * @param  list<array{type: string, resource_type?: ?string, ref?: int|string|null}>  $scopes
     * @return RoleAssignment|null null bila kunci idempotensi sudah dipakai
     */
    public function handle(User $actor, User $user, Role $role, array $scopes, string $from, ?string $to, string $reason, string $key): ?RoleAssignment
    {
        Gate::forUser($actor)->authorize('RBAC.assign');

        if ($actor->is($user)) {
            $this->deny($actor, 'self_assignment', ['role' => $role->key]);
        }

        $result = null;

        $this->once($key, function () use ($actor, $user, $role, $scopes, $from, $to, $reason, &$result) {
            $normalized = $this->normalize($scopes);
            $version = $this->liveVersion($role);

            if ($user->status !== UserStatus::Active) {
                throw ValidationException::withMessages(['user' => __('rbac::rbac.errors.user_not_assignable')]);
            }

            $fromDate = Carbon::parse($from)->startOfDay();
            $toDate = $to === null ? null : Carbon::parse($to)->startOfDay();
            if ($toDate !== null && $toDate->lt($fromDate)) {
                throw ValidationException::withMessages(['effective_to' => __('rbac::rbac.errors.bad_window')]);
            }

            // Kewenangan pemberi atas scope yang diminta.
            if (ScopeCoverage::findGrant($this->evaluator, $actor, 'RBAC.assign', $normalized) === null) {
                $this->deny($actor, 'scope_exceeds_grantor', ['role' => $role->key, 'user' => $user->id]);
            }

            $this->assertNoDuplicate($user, $role, $normalized, $fromDate, $toDate);

            $pending = $this->parameters->get('rbac.critical_grant_requires_approval') // TODO-DEC-08
                && AccessChange::isCritical($version);

            $assignment = RoleAssignment::create([
                'user_id' => $user->id, 'role_id' => $role->id,
                'effective_from' => $fromDate->toDateString(), 'effective_to' => $toDate?->toDateString(),
                'status' => $pending ? 'pending_approval' : 'active',
                'granted_by' => $actor->id, 'reason' => mb_substr($reason, 0, 500),
            ]);

            foreach ($normalized as $scope) {
                AssignmentScope::create([
                    'assignment_id' => $assignment->id, 'scope_type' => $scope['type']->value,
                    'resource_type' => $scope['resource_type'], 'scope_ref' => $scope['ref'],
                ]);
            }

            if (! $pending) {
                AccessChange::apply([$user->id], revokeSessions: false);
            }

            $this->audit->record('rbac.assignment.created', actor: $actor, object: $assignment, critical: true, version: $version->version,
                scope: array_map(fn ($s) => $s['type']->value.($s['ref'] ? ':'.$s['ref'] : ''), $normalized),
                metadata: ['user_id' => $user->id, 'role' => $role->key, 'status' => $assignment->status, 'reason' => $reason]);

            $result = $assignment->load('scopes');
        });

        return $result;
    }

    /** @return list<array{type: ScopeType, resource_type: ?string, ref: ?int}> */
    private function normalize(array $scopes): array
    {
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => __('rbac::rbac.errors.scope_required')]);
        }

        try {
            return array_map(fn ($s) => ScopeCoverage::normalize($s), array_values($scopes));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['scopes' => __('rbac::rbac.errors.scope_invalid')]);
        }
    }

    private function liveVersion(Role $role): RoleVersion
    {
        $role = Role::query()->find($role->id);
        $version = $role && $role->revoked_at === null && $role->current_version_id ? RoleVersion::query()->where('status', 'active')->find($role->current_version_id) : null;

        return $version ?? throw ValidationException::withMessages(['role' => __('rbac::rbac.errors.role_not_assignable')]);
    }

    private function assertNoDuplicate(User $user, Role $role, array $normalized, Carbon $from, ?Carbon $to): void
    {
        $signature = fn (array $scopes) => collect($scopes)->map(fn ($s) => $s['type']->value.'|'.$s['resource_type'].'|'.$s['ref'])->sort()->implode(',');
        $wanted = $signature($normalized);

        $existing = RoleAssignment::query()->with('scopes')->where('user_id', $user->id)->where('role_id', $role->id)
            ->whereIn('status', ['active', 'pending_approval'])->get();

        foreach ($existing as $row) {
            $overlaps = ($row->effective_to === null || $row->effective_to->gte($from)) && ($to === null || $row->effective_from->lte($to));
            $same = $signature($row->scopes->map(fn ($s) => ['type' => ScopeType::from($s->scope_type), 'resource_type' => $s->resource_type, 'ref' => $s->scope_ref === null ? null : (int) $s->scope_ref])->all()) === $wanted;

            if ($overlaps && $same) {
                throw ValidationException::withMessages(['role' => __('rbac::rbac.errors.duplicate_assignment')]);
            }
        }
    }

    private function deny(User $actor, string $reason, array $metadata): never
    {
        $this->audit->record('rbac.grant.denied', actor: $actor, result: 'denied', metadata: ['reason' => $reason] + $metadata);

        throw new AuthorizationException(__('rbac::rbac.errors.grant_denied'));
    }
}
