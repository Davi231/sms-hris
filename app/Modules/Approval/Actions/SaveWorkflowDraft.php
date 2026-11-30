<?php

namespace App\Modules\Approval\Actions;

use App\Models\User;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Modules\Rbac\Models\Permission;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\ScopeCoverage;
use App\Support\Scope\ScopeType;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * APR-001: membuat atau mengubah DRAF workflow (versi berikutnya untuk jenis + scope itu). Draf tidak berlaku
 * sampai diaktifkan orang lain (ActivateWorkflow). Perlu APR.configure.
 */
class SaveWorkflowDraft
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly ApprovalTypes $types) {}

    /**
     * @param  array{transaction_type: string, name: string, scope: array{type: string, resource_type?: ?string, ref?: int|string|null}, separation_of_duties?: bool, steps: list<array{position: int, name: string, permission: string, fallback_permission?: string}>}  $data
     */
    public function handle(User $actor, ?ApprovalWorkflow $workflow, array $data, string $key): ?ApprovalWorkflow
    {
        Gate::forUser($actor)->authorize('APR.configure');

        $result = null;

        $this->once($key, function () use ($actor, $workflow, $data, &$result) {
            $scope = $this->scope($data['scope'] ?? []);
            $steps = $this->steps($data['steps'] ?? []);

            if (! $this->types->has($data['transaction_type'] ?? '')) {
                throw ValidationException::withMessages(['transaction_type' => __('apr::apr.errors.unknown_type')]);
            }

            if (trim($data['name'] ?? '') === '') {
                throw ValidationException::withMessages(['name' => __('apr::apr.errors.name_required')]);
            }

            if ($workflow !== null) {
                $workflow = ApprovalWorkflow::query()->lockForUpdate()->findOrFail($workflow->id);

                if ($workflow->status !== 'draft') {
                    throw ValidationException::withMessages(['workflow' => __('apr::apr.errors.only_draft_editable')]);
                }

                $workflow->update(['name' => $data['name'], 'separation_of_duties' => (bool) ($data['separation_of_duties'] ?? true), 'last_edited_by' => $actor->id]);
                $workflow->steps()->delete();
            } else {
                $version = (int) ApprovalWorkflow::query()->where('transaction_type', $data['transaction_type'])->where('scope_key', $scope['key'])->max('version') + 1;

                $workflow = ApprovalWorkflow::create([
                    'transaction_type' => $data['transaction_type'], 'name' => $data['name'], 'scope_type' => $scope['type'], 'resource_type' => $scope['resource_type'],
                    'scope_ref' => $scope['ref'], 'scope_key' => $scope['key'], 'version' => $version, 'status' => 'draft',
                    'separation_of_duties' => (bool) ($data['separation_of_duties'] ?? true), 'created_by' => $actor->id, 'last_edited_by' => $actor->id,
                ]);
            }

            foreach ($steps as $step) {
                ApprovalWorkflowStep::create($step + ['workflow_id' => $workflow->id]);
            }

            $this->audit->record('approval.workflow.saved', actor: $actor, object: $workflow, critical: true, version: $workflow->version,
                metadata: ['type' => $workflow->transaction_type, 'scope' => $workflow->scope_key, 'steps' => count($steps)]);

            $result = $workflow->load('steps');
        });

        return $result;
    }

    /** @return array{type: string, resource_type: ?string, ref: ?int, key: string} */
    private function scope(array $scope): array
    {
        try {
            $n = ScopeCoverage::normalize($scope + ['type' => 'company']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['scope' => __('apr::apr.errors.scope_invalid')]);
        }

        $key = match (true) {
            $n['type'] === ScopeType::Company => 'company',
            $n['type'] === ScopeType::Resource => "resource:{$n['resource_type']}:{$n['ref']}",
            default => "{$n['type']->value}:{$n['ref']}",
        };

        return ['type' => $n['type']->value, 'resource_type' => $n['resource_type'], 'ref' => $n['ref'], 'key' => $key];
    }

    /** @return list<array{position: int, slot: int, name: string, permission: string, fallback_permission: string}> */
    private function steps(array $steps): array
    {
        if ($steps === []) {
            throw ValidationException::withMessages(['steps' => __('apr::apr.errors.steps_required')]);
        }

        $known = Permission::query()->pluck('key')->flip();
        $slots = [];
        $out = [];

        foreach (array_values($steps) as $step) {
            $position = (int) ($step['position'] ?? 0);
            $permission = (string) ($step['permission'] ?? '');
            $fallback = (string) ($step['fallback_permission'] ?? 'APR.fallback');

            if ($position < 1 || trim((string) ($step['name'] ?? '')) === '' || ! $known->has($permission) || ! $known->has($fallback)) {
                throw ValidationException::withMessages(['steps' => __('apr::apr.errors.step_invalid')]);
            }

            $slots[$position] = ($slots[$position] ?? 0) + 1;
            $out[] = ['position' => $position, 'slot' => $slots[$position], 'name' => trim($step['name']), 'permission' => $permission, 'fallback_permission' => $fallback];
        }

        return $out;
    }
}
