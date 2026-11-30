<?php

namespace App\Modules\Tax\Actions;

use App\Models\User;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Tax\TaxRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Facades\Gate;

/** Metode manual: Tax mengisi jumlah pajak satu karyawan pada satu periode, beralasan; menunggu reviu orang lain. */
class EnterTaxAmount
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly AuditLogger $audit) {}

    public function handle(User $actor, TaxResult $row, ?string $amount, ?string $reason, string $idempotencyKey): ?TaxResult
    {
        Gate::forUser($actor)->authorize('TAX.calculate', $this->scope->subject($row->employee));

        $result = null;

        $this->once('tax.amount.'.$idempotencyKey, function () use ($actor, $row, $amount, $reason, &$result) {
            $locked = TaxResult::query()->lockForUpdate()->findOrFail($row->id);
            $amount = str_replace(',', '.', trim((string) $amount));
            $reason = trim((string) $reason);

            if ($locked->rule?->method !== 'manual' || ! is_numeric($amount) || (float) $amount < 0 || $reason === '') {
                TaxRules::fail('amount', 'manual');
            }

            $locked->update(['amount' => (string) round((float) $amount, 2), 'reason' => mb_substr($reason, 0, 500), 'status' => 'calculated', 'issue' => null, 'calculated_by' => $actor->getKey(), 'reviewed_by' => null, 'reviewed_at' => null]);
            $this->audit->record('tax.result.entered', actor: $actor, object: $locked, critical: true, metadata: ['period' => $locked->period_id, 'reason' => $reason]);
            $result = $locked->fresh();
        });

        return $result;
    }
}
