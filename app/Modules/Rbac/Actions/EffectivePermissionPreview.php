<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ResolvedAssignment;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/**
 * Preview effective permission (UI-RBAC-01): hak berlaku seorang user pada suatu tanggal, per penugasan,
 * dan simulasi "bisakah user ini melakukan X pada objek Y". Memakai AccessEvaluator yang sama dengan keputusan nyata.
 */
class EffectivePermissionPreview
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly AuditLogger $audit) {}

    /** @return array{user: array<string, mixed>, date: string, mfa_required: bool, assignments: list<array<string, mixed>>, pending: list<array<string, mixed>>} */
    public function handle(User $actor, User $target, ?CarbonInterface $on = null): array
    {
        Gate::forUser($actor)->authorize('RBAC.preview');
        $on ??= BusinessDate::now();

        $this->audit->record('rbac.preview', actor: $actor, object: $target, metadata: ['date' => $on->toDateString()]);

        $assignments = $this->evaluator->assignments($target, $on);
        $critical = Permission::query()->where('is_critical', true)->pluck('key')->flip();

        return [
            'user' => ['id' => $target->id, 'name' => $target->name, 'status' => $target->status->value],
            'date' => $on->toDateString(),
            'mfa_required' => $this->evaluator->requiresMfa($target, $on),
            'assignments' => array_map(fn (ResolvedAssignment $a) => [
                'id' => $a->id,
                'role' => $a->roleKey,
                'role_name' => $a->roleName,
                'version' => $a->version,
                'from' => $a->from->toDateString(),
                'to' => $a->to?->toDateString(),
                'scopes' => array_map(fn ($s) => self::scopeLabel($s), $a->scopes),
                'permissions' => array_map(fn ($key) => ['key' => $key, 'critical' => $critical->has($key)], array_keys($a->permissions)),
                'fields' => $a->fields,
            ], $assignments),
            'pending' => RoleAssignment::query()->with('role')->where('user_id', $target->id)->where('status', 'pending_approval')->get()
                ->map(fn ($row) => ['id' => $row->id, 'role' => $row->role->key, 'role_name' => $row->role->name, 'from' => $row->effective_from->toDateString()])->all(),
        ];
    }

    /**
     * Simulasi: apakah $target boleh $permission atas objek berscope $attributes (dan pembuat/status bila relevan).
     *
     * @param  array<string, mixed>  $attributes  atribut scope; kunci khusus 'creator' dan 'status'
     * @return array{allowed: bool, reason: ?string, assignment_id: ?int}
     */
    public function check(User $actor, User $target, string $permission, array $attributes, ?CarbonInterface $on = null): array
    {
        Gate::forUser($actor)->authorize('RBAC.preview');

        $creator = (int) ($attributes['creator'] ?? 0);
        $status = (string) ($attributes['status'] ?? 'submitted');
        unset($attributes['creator'], $attributes['status']);

        $decision = $this->evaluator->simulate($target, $permission, new SimulatedResource($attributes, $creator, $status), $on, ['ignore_mfa' => true]);

        return ['allowed' => $decision->allowed, 'reason' => $decision->reason?->value, 'assignment_id' => $decision->assignmentId];
    }

    /** @param array{type: ScopeType, resource_type: ?string, ref: ?int} $scope */
    public static function scopeLabel(array $scope): string
    {
        $label = $scope['type']->label();

        return match (true) {
            $scope['type'] === ScopeType::Resource => "{$label} {$scope['resource_type']} #{$scope['ref']}",
            $scope['ref'] !== null => "{$label} #{$scope['ref']}",
            default => $label,
        };
    }
}
