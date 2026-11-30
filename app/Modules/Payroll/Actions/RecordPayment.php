<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Payroll\Events\PaymentsRecorded;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** PAY-006: catat pembayaran dengan referensi bank. Mengulang pada pembayaran yang sama tidak membayar dua kali. */
class RecordPayment
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly PayRules $rules) {}

    /** @param list<int> $paymentIds */
    public function handle(User $actor, PayrollPeriod $period, array $paymentIds, ?string $bankReference, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('PAY.payment', new SimulatedResource($period->scopeAttributes()));

        $result = null;

        $this->once('pay.paid.'.$idempotencyKey, function () use ($actor, $period, $paymentIds, $bankReference, &$result) {
            $locked = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            $reference = trim((string) $bankReference);

            if (! in_array($locked->getAttribute('status'), ['payment_pending', 'paid'], true)) {
                PayRules::fail('period', 'status');
            }

            if (! $this->rules->mayHandlePayment($actor, $locked)) {
                PayRules::fail('period', 'payer');
            }

            if ($reference === '' || $paymentIds === []) {
                PayRules::fail('bank_reference', 'bank_reference');
            }

            $rows = Payment::query()->where('period_id', $locked->id)->whereIn('id', $paymentIds)->where('status', 'pending')->lockForUpdate()->get();
            $rows->each->update(['status' => 'paid', 'bank_reference' => mb_substr($reference, 0, 100), 'paid_by' => $actor->getKey(), 'paid_at' => now()]);

            if ($locked->getAttribute('status') === 'payment_pending' && ! Payment::query()->where('period_id', $locked->id)->where('status', 'pending')->exists()) {
                $locked->update(['status' => 'paid']);
            }

            if ($rows->isNotEmpty()) {
                PaymentsRecorded::dispatch($locked->id, $rows->pluck('employee_id')->all(), mb_substr($reference, 0, 100), (int) $actor->getKey());
            }

            $this->audit->record('payroll.payment.recorded', actor: $actor, object: $locked, critical: true, metadata: ['count' => $rows->count(), 'bank_reference' => $reference]);
            $result = $rows->count();
        });

        return $result;
    }
}
