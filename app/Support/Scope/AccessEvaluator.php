<?php

namespace App\Support\Scope;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Models\RoleVersionField;
use App\Modules\Rbac\Models\RoleVersionPermission;
use App\Support\Approval\Approvable;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * SATU-SATUNYA tempat evaluasi akses (PRD L.1; CLAUDE.md aturan 1). Gate, policy, middleware,
 * preview, dan Action memanggil kelas ini; jangan menulis cek akses sendiri di tempat lain.
 *
 *  1. sesi, identitas (status akun), dan MFA
 *  2. permission modul.aksi
 *  3. scope yang menempel pada penugasan yang memberi permission itu, pada tanggal efektif
 *  4. field, status workflow, self-approval, feature flag
 *  5. audit (penolakan selalu; aksi kritis yang diizinkan)
 *
 * Aksi dari satu penugasan tidak pernah meminjam scope atau field penugasan lain.
 * Tidak ada izin implisit untuk siapa pun (termasuk Super Admin).
 */
class AccessEvaluator
{
    /** @var array<string, list<ResolvedAssignment>> */
    private array $memo = [];

    /** @var array<string, bool> */
    private array $criticalMemo = [];

    public function __construct(
        private readonly SubordinateResolver $subordinates,
        private readonly MfaContext $mfa,
        private readonly AuditLogger $audit,
        private readonly Parameters $parameters,
    ) {}

    /** @param array{field?: string, level?: string, audit?: bool, ignore_mfa?: bool} $options */
    public function decide(?User $user, string $permission, ?object $object = null, ?CarbonInterface $on = null, array $options = []): AccessDecision
    {
        $decision = $this->evaluate($user, $permission, $object, $on ?? BusinessDate::now(), $options);

        if ($options['audit'] ?? true) {
            $this->record($user, $permission, $object, $decision, $options);
        }

        return $decision;
    }

    /** Sama persis dengan decide() tetapi tidak menulis audit (preview, pemfilteran field). */
    public function simulate(?User $user, string $permission, ?object $object = null, ?CarbonInterface $on = null, array $options = []): AccessDecision
    {
        return $this->decide($user, $permission, $object, $on, $options + ['audit' => false]);
    }

    /**
     * Penugasan aktif milik user pada tanggal tertentu (untuk preview dan filter daftar).
     *
     * @return list<ResolvedAssignment>
     */
    public function assignments(User $user, ?CarbonInterface $on = null): array
    {
        $on ??= BusinessDate::now();
        $key = $user->getKey().':'.$user->permission_version.':'.$on->toDateString();

        return $this->memo[$key] ??= $this->load($user, $on);
    }

    /**
     * Penugasan yang memberi permission tertentu (tiap penugasan membawa scope-nya sendiri).
     *
     * @return list<ResolvedAssignment>
     */
    public function grantsFor(User $user, string $permission, ?CarbonInterface $on = null): array
    {
        return array_values(array_filter($this->assignments($user, $on), fn (ResolvedAssignment $a) => $a->grants($permission)));
    }

    public function requiresMfa(User $user, ?CarbonInterface $on = null): bool
    {
        // MFA admin di belakang parameter CFG (default mati): bendera role diabaikan bila parameter mati.
        if (! $this->parameters->get('auth.admin_mfa_required')) { // TODO-DEC-08
            return false;
        }

        foreach ($this->assignments($user, $on) as $assignment) {
            if ($assignment->requiresMfa) {
                return true;
            }
        }

        return false;
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    private function evaluate(?User $user, string $permission, ?object $object, CarbonInterface $on, array $options): AccessDecision
    {
        // 1. sesi, identitas, MFA
        if ($user === null) {
            return AccessDecision::deny(DenialReason::NoSession);
        }

        if (! $user->isActive()) {
            return AccessDecision::deny(DenialReason::AccountInactive);
        }

        $assignments = $this->assignments($user, $on);

        // ignore_mfa: hanya untuk preview hak user lain (sesi pemeriksa bukan sesi user itu).
        if (! ($options['ignore_mfa'] ?? false) && $this->requiresMfa($user, $on) && ! $this->mfa->verified($user)) {
            return AccessDecision::deny(DenialReason::MfaRequired);
        }

        // feature flag (TODO CFG: pindah ke parameter berversi)
        $module = strtok($permission, '.');
        if (config("hris.features.{$module}") === false) {
            return AccessDecision::deny(DenialReason::FeatureDisabled);
        }

        // 2. permission modul.aksi
        $candidates = array_values(array_filter($assignments, fn (ResolvedAssignment $a) => $a->grants($permission)));
        if ($candidates === []) {
            return AccessDecision::deny(DenialReason::NoPermission);
        }

        // 3. scope milik penugasan itu sendiri
        if ($object !== null) {
            $candidates = array_values(array_filter($candidates, fn (ResolvedAssignment $a) => $this->scopeMatches($a, $user, $object, $on)));
            if ($candidates === []) {
                return AccessDecision::deny(DenialReason::OutOfScope);
            }
        }

        // 4a. field: harus ada pada penugasan yang sama
        if (isset($options['field'])) {
            $level = $options['level'] ?? 'view';
            $candidates = array_values(array_filter($candidates, fn (ResolvedAssignment $a) => $this->levelSatisfies($a->fieldLevel($options['field']), $level)));
            if ($candidates === []) {
                return AccessDecision::deny(DenialReason::FieldForbidden);
            }
        }

        // 4b. status workflow dan self-approval
        if ($object instanceof Approvable && str_ends_with($permission, '.approve')) {
            if ($object->creatorId() === $user->getKey()) {
                return AccessDecision::deny(DenialReason::SelfApproval);
            }

            if (! in_array($object->status(), ['submitted', 'in_review'], true)) {
                return AccessDecision::deny(DenialReason::StatusNotAllowed);
            }
        }

        return AccessDecision::allow($candidates[0]->id);
    }

    private function levelSatisfies(?string $has, string $needs): bool
    {
        return match ($has) {
            'edit' => true,
            'view' => $needs === 'view',
            default => false,
        };
    }

    private function scopeMatches(ResolvedAssignment $assignment, User $user, object $object, CarbonInterface $on): bool
    {
        $attributes = $object instanceof ScopedResource ? $object->scopeAttributes() : null;

        foreach ($assignment->scopes as $scope) {
            if ($scope['type'] === ScopeType::Company) {
                return true;
            }

            if ($attributes === null) {
                continue; // objek tanpa info scope: default deny
            }

            $matched = match ($scope['type']) {
                ScopeType::Unit, ScopeType::Region, ScopeType::Project, ScopeType::Site => $this->contains($attributes[$scope['type']->value] ?? null, $scope['ref']),
                ScopeType::Own => isset($attributes['owner_user_id']) && (int) $attributes['owner_user_id'] === (int) $user->getKey(),
                ScopeType::Subordinates => isset($attributes['subject_user_id'])
                    && $this->subordinates->isSubordinate($user, (int) $attributes['subject_user_id'], $on),
                ScopeType::Resource => $this->contains($attributes['resource'][$scope['resource_type']] ?? null, $scope['ref']),
            };

            if ($matched) {
                return true;
            }
        }

        return false;
    }

    private function contains(mixed $attribute, ?int $ref): bool
    {
        if ($attribute === null || $ref === null) {
            return false;
        }

        return in_array($ref, array_map('intval', (array) $attribute), true);
    }

    /** @return list<ResolvedAssignment> */
    private function load(User $user, CarbonInterface $on): array
    {
        $day = $on->toDateString();

        $rows = RoleAssignment::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->effectiveOn($day)
            ->whereHas('role', fn ($q) => $q->whereNull('revoked_at')->whereNotNull('current_version_id'))
            ->with(['scopes', 'role'])
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $versions = RoleVersion::query()
            ->whereIn('id', $rows->pluck('role.current_version_id')->unique())
            ->where('status', 'active')
            ->get()
            ->keyBy('id');

        $permissions = RoleVersionPermission::query()->whereIn('role_version_id', $versions->keys())->get()->groupBy('role_version_id');
        $fields = RoleVersionField::query()->whereIn('role_version_id', $versions->keys())->get()->groupBy('role_version_id');

        $resolved = [];

        foreach ($rows as $row) {
            $version = $versions->get($row->role->current_version_id);
            if ($version === null) {
                continue; // versi belum/tidak lagi aktif
            }

            $resolved[] = new ResolvedAssignment(
                id: $row->id,
                roleId: $row->role_id,
                roleKey: $row->role->key,
                roleName: $row->role->name,
                versionId: $version->id,
                version: $version->version,
                requiresMfa: (bool) $version->requires_mfa,
                permissions: ($permissions->get($version->id) ?? collect())->mapWithKeys(fn ($p) => [$p->permission_key => true])->all(),
                fields: ($fields->get($version->id) ?? collect())->mapWithKeys(fn ($f) => [$f->field_key => $f->level])->all(),
                scopes: $row->scopes->map(fn ($s) => [
                    'type' => ScopeType::from($s->scope_type),
                    'resource_type' => $s->resource_type,
                    'ref' => $s->scope_ref === null ? null : (int) $s->scope_ref,
                ])->all(),
                from: $row->effective_from,
                to: $row->effective_to,
            );
        }

        return $resolved;
    }

    private function record(?User $user, string $permission, ?object $object, AccessDecision $decision, array $options): void
    {
        if (! $decision->allowed) {
            $this->audit->record('access.denied', actor: $user, object: $object instanceof Model ? $object : null,
                result: 'denied', metadata: array_filter([
                    'permission' => $permission,
                    'reason' => $decision->reason->value,
                    'field' => $options['field'] ?? null,
                ]));

            return;
        }

        if ($this->isCritical($permission)) {
            $this->audit->record('access.critical', actor: $user, object: $object instanceof Model ? $object : null,
                metadata: ['permission' => $permission, 'assignment_id' => $decision->assignmentId]);
        }
    }

    private function isCritical(string $permission): bool
    {
        return $this->criticalMemo[$permission] ??= (bool) Permission::query()->where('key', $permission)->value('is_critical');
    }
}
