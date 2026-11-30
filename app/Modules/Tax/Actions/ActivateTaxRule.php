<?php

namespace App\Modules\Tax\Actions;

use App\Models\User;
use App\Modules\Tax\Models\TaxRule;
use App\Modules\Tax\TaxRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Aturan pajak diaktifkan oleh orang selain pembuatnya. */
class ActivateTaxRule
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, TaxRule $rule, string $idempotencyKey): ?TaxRule
    {
        Gate::forUser($actor)->authorize('TAX.review', new SimulatedResource([]));

        $result = null;

        $this->once('tax.rule.activate.'.$idempotencyKey, function () use ($actor, $rule, &$result) {
            $locked = TaxRule::query()->lockForUpdate()->findOrFail($rule->id);

            if ($locked->status !== 'draft') {
                TaxRules::fail('method', 'not_draft');
            }

            if ($locked->created_by === $actor->getKey()) {
                TaxRules::fail('method', 'own');
            }

            $locked->update(['status' => 'active', 'activated_by' => $actor->getKey()]);
            $this->audit->record('tax.rule.activated', actor: $actor, object: $locked, critical: true, version: $locked->version);
            $result = $locked->fresh();
        });

        return $result;
    }
}
