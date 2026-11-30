<?php

namespace App\Modules\Tax\Actions;

use App\Models\User;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Tax\TaxRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Facades\Gate;

/** WF-TAX Calculated -> Reviewed oleh orang selain penghitung; hasil yang masih kurang tidak ikut direviu. */
class ReviewTaxPeriod
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly AuditLogger $audit) {}

    public function handle(User $actor, int $periodId, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('TAX.review');

        $result = null;

        $this->once('tax.review.'.$idempotencyKey, function () use ($actor, $periodId, &$result) {
            $rows = TaxResult::query()->where('period_id', $periodId)->where('status', 'calculated')->whereIn('employee_id', $this->scope->employees($actor, ['TAX.review'])->select('employees.id'))->lockForUpdate()->get()
                ->reject(fn (TaxResult $r) => $r->calculated_by === $actor->getKey());

            if ($rows->isEmpty()) {
                TaxRules::fail('period', 'nothing');
            }

            $rows->each->update(['status' => 'reviewed', 'reviewed_by' => $actor->getKey(), 'reviewed_at' => now()]);
            $this->audit->record('tax.period.reviewed', actor: $actor, critical: true, metadata: ['period' => $periodId, 'count' => $rows->count()]);
            $result = $rows->count();
        });

        return $result;
    }
}
