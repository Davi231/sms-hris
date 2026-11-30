<?php

namespace App\Modules\Approval\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Draf -> Aktif oleh orang lain dengan APR.publish (maker-checker lewat ApprovalEngine::approve). Versi aktif sebelumnya
 * untuk jenis + scope yang sama berakhir sehari sebelum versi ini berlaku; tidak ada yang dihapus.
 */
class ActivateWorkflow
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, ApprovalWorkflow $workflow, ?string $effectiveFrom, string $key): ?ApprovalWorkflow
    {
        Gate::forUser($actor)->authorize('APR.publish');

        $result = null;

        $this->once($key, function () use ($actor, $workflow, $effectiveFrom, &$result) {
            $locked = ApprovalWorkflow::query()->lockForUpdate()->findOrFail($workflow->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['workflow' => __('apr::apr.errors.only_draft_editable')]);
            }

            $this->engine->approve($locked, $actor); // pengaktif != pengubah terakhir

            $from = Carbon::parse($effectiveFrom ?? BusinessDate::today())->startOfDay();
            if ($from->lt(BusinessDate::now())) {
                throw ValidationException::withMessages(['effective_from' => __('apr::apr.errors.effective_past')]);
            }

            ApprovalWorkflow::query()->where('transaction_type', $locked->transaction_type)->where('scope_key', $locked->scope_key)
                ->where('status', 'active')->where('id', '!=', $locked->id)->get()->each(function (ApprovalWorkflow $previous) use ($from) {
                    $previous->update(['effective_to' => $from->copy()->subDay()->toDateString(), 'status' => $from->lte(BusinessDate::now()) ? 'retired' : 'active']);
                });

            $locked->update(['status' => 'active', 'effective_from' => $from->toDateString(), 'effective_to' => null, 'activated_by' => $actor->id, 'activated_at' => now()]);

            $this->audit->record('approval.workflow.activated', actor: $actor, object: $locked, critical: true, version: $locked->version,
                metadata: ['type' => $locked->transaction_type, 'scope' => $locked->scope_key, 'effective_from' => $from->toDateString()]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
