<?php

namespace App\Modules\Reimbursement\Actions;

use App\Models\User;
use App\Modules\Notification\Notifier;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Reimbursement\ClaimRules;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** REI-004: antrekan pembayaran lewat finance atau payroll (tidak keduanya), catat pembayaran, tarik antrean, atau batalkan klaim disetujui yang belum dibayar. */
class ProgressClaim
{
    use Idempotent;

    public function __construct(private readonly SavePayAdjustment $adjustments, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public const STEPS = ['finance', 'payroll', 'paid', 'detach', 'revoke'];

    /** @param array<string, mixed> $data  period_id (payroll), reference (paid), reason (revoke) */
    public function handle(User $actor, ReimbursementClaim $claim, string $step, array $data, string $idempotencyKey): ?ReimbursementClaim
    {
        abort_unless(in_array($step, self::STEPS, true), 404);
        $this->authorize($actor, $claim, $step);

        $result = null;

        $this->once('rei.'.$step.'.'.$claim->id.'.'.$idempotencyKey, function () use ($actor, $claim, $step, $data, $idempotencyKey, &$result) {
            $row = ReimbursementClaim::query()->lockForUpdate()->findOrFail($claim->id);
            $status = $row->getAttribute('status');

            if (in_array($step, ['finance', 'payroll'], true)) {
                if ($status !== 'approved') {
                    ClaimRules::fail('claim', 'status');
                }

                // UAT-REI: bukti yang sama tidak boleh masuk pembayaran dua kali, lewat jalur mana pun.
                if (ReimbursementClaim::query()->whereKeyNot($row->id)->where('evidence_sha256', $row->evidence_sha256)->whereIn('status', ['payment_pending', 'paid'])->exists()) {
                    ClaimRules::fail('claim', 'duplicate_paid');
                }

                $values = ['status' => 'payment_pending', 'channel' => $step, 'paid_key' => $row->evidence_sha256];

                if ($step === 'payroll') {
                    $period = PayrollPeriod::query()->find((int) ($data['period_id'] ?? 0)) ?? ClaimRules::fail('period_id', 'period');
                    $adjustment = $this->adjustments->handle($actor, $period, [
                        'employee_number' => $row->employee->employee_number, 'code' => 'REIMB-'.$row->id, 'name' => 'Reimbursement '.$row->number(), 'kind' => 'earning',
                        'amount' => (string) $row->amount, 'taxable' => false, 'reason' => 'Klaim '.$row->number(), // TODO-DEC-04: perlakuan pajak belum diputuskan
                    ], 'rei-'.$row->id.'-'.$idempotencyKey) ?? ClaimRules::fail('period_id', 'period');
                    $values += ['pay_period_id' => $period->id, 'pay_adjustment_id' => $adjustment->id];
                }

                try {
                    $row->update($values);
                } catch (UniqueConstraintViolationException) {
                    ClaimRules::fail('claim', 'duplicate_paid');
                }
            } elseif ($step === 'revoke') {
                // Aturan 5: keputusan final dikoreksi lewat pembatalan beralasan, selama belum masuk pembayaran.
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($status !== 'approved') {
                    ClaimRules::fail('claim', 'status');
                }

                if ($reason === '') {
                    ClaimRules::fail('reason', 'reason');
                }

                $row->update(['status' => 'cancelled', 'decision_note' => mb_substr($reason, 0, 500)]);
            } elseif ($step === 'paid') {
                $reference = trim((string) ($data['reference'] ?? ''));

                if ($status !== 'payment_pending' || $row->channel !== 'finance') {
                    ClaimRules::fail('claim', 'status');
                }

                if ($reference === '') {
                    ClaimRules::fail('reference', 'reference');
                }

                $row->update(['status' => 'paid', 'payment_reference' => mb_substr($reference, 0, 100), 'paid_at' => now(), 'paid_by' => $actor->getKey()]);

                if ($row->employee->user_id) {
                    $this->notifier->notify('rei.claim.paid', [$row->employee->user_id], ['request' => $row->number()], ['route' => 'rei.mine.show', 'params' => ['claim' => $row->id]], 'rei.paid.'.$row->id);
                }
            } else {
                if ($status !== 'payment_pending') {
                    ClaimRules::fail('claim', 'status');
                }

                // Boleh dilepas bila komponennya sudah dicabut, atau periode itu pasti tidak akan pernah membayar karyawan ini.
                if ($row->channel === 'payroll' && PayAdjustment::query()->whereKey($row->pay_adjustment_id)->whereNull('removed_at')->exists() && ! $row->period->willNeverPay($row->employee_id)) {
                    ClaimRules::fail('claim', 'still_in_payroll');
                }

                $row->update(['status' => 'approved', 'channel' => null, 'pay_period_id' => null, 'pay_adjustment_id' => null, 'paid_key' => null]);
            }

            $this->audit->record('reimbursement.claim.'.['finance' => 'queued', 'payroll' => 'queued', 'paid' => 'paid', 'detach' => 'detached', 'revoke' => 'reversed'][$step], actor: $actor, object: $row, critical: true,
                metadata: ['channel' => $row->channel, 'period' => $row->pay_period_id]);
            $result = $row->fresh();
        });

        return $result;
    }

    private function authorize(User $actor, ReimbursementClaim $claim, string $step): void
    {
        Gate::forUser($actor)->authorize('REI.view', $claim);
        $party = [(int) $claim->employee->user_id, (int) $claim->created_by];

        if ($step === 'revoke') {
            // Sesudah keputusan final, izin persetujuan dinilai menurut scope saja; penyetuju boleh membatalkan keputusannya.
            Gate::forUser($actor)->authorize('REI.approve', new SimulatedResource($claim->scopeAttributes()));
        } else {
            if ($step === 'payroll' || ($step === 'detach' && $claim->channel === 'payroll')) {
                $step === 'detach' ? Gate::forUser($actor)->authorize('PAY.adjust', $claim->period) : Gate::forUser($actor)->authorize('PAY.adjust');
            } else {
                Gate::forUser($actor)->authorize('REI.payment', $claim);
            }

            $party[] = (int) $claim->approved_by; // aturan 4: pembayaran terpisah dari persetujuan
        }

        if (in_array((int) $actor->getKey(), array_filter($party), true)) {
            throw new AuthorizationException(__('rei::rei.errors.separation'));
        }
    }
}
