<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\BillingRules;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Config\Parameters;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** BIL-003/004: reviu oleh orang lain, ajukan persetujuan, terbitkan dengan nomor unik, catat pembayaran, atau batalkan. */
class ProgressInvoice
{
    use Idempotent;

    public function __construct(private readonly ApprovalEngine $engine, private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /** langkah => [izin, status asal] */
    public const STEPS = [
        'review' => ['BIL.review', ['calculated']],
        'submit' => ['BIL.manage', ['reviewed']],
        'issue' => ['BIL.manage', ['approved']],
        'paid' => ['BIL.manage', ['issued']],
        'void' => ['BIL.approve', ['draft', 'calculated', 'reviewed', 'returned', 'approved', 'issued']],
    ];

    /** @param array<string, mixed> $data  reference, reason */
    public function handle(User $actor, Invoice $invoice, string $step, array $data, string $idempotencyKey): ?Invoice
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        [$permission, $from] = self::STEPS[$step];
        // Pembatalan dapat terjadi sesudah keputusan final, jadi izin persetujuan dinilai menurut scope saja.
        Gate::forUser($actor)->authorize($permission, $permission === 'BIL.approve' ? new SimulatedResource($invoice->scopeAttributes()) : $invoice);

        $result = null;

        $this->once('bil.'.$step.'.'.$invoice->id.'.'.$idempotencyKey, function () use ($actor, $invoice, $step, $from, $data, $idempotencyKey, &$result) {
            $row = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! in_array($row->getAttribute('status'), $from, true)) {
                BillingRules::fail('invoice', 'status');
            }

            if ($step === 'review') {
                if (in_array((int) $actor->getKey(), $row->shapers(), true)) {
                    throw new AuthorizationException(__('bil::bil.errors.separation'));
                }

                $row->update(['status' => 'reviewed', 'reviewed_by' => $actor->getKey()]);
            } elseif ($step === 'submit') {
                $this->engine->submit($row, 'bil.invoice', $actor, $row->label().' · '.$row->project->code, 'bil.engine.'.$row->id.'.'.$idempotencyKey); // tanpa nominal
            } elseif ($step === 'issue') {
                // Penyesuaian hanya terbit selama invoice asalnya masih berlaku.
                if ($row->kind === 'adjustment' && ! Invoice::query()->whereKey($row->source_id)->whereIn('status', ['issued', 'paid'])->lockForUpdate()->exists()) {
                    BillingRules::fail('invoice', 'source_void');
                }

                $row->update(['status' => 'issued', 'number' => $this->nextNumber(), 'issued_by' => $actor->getKey(), 'issued_at' => now()]);
            } elseif ($step === 'paid') {
                $reference = trim((string) ($data['reference'] ?? ''));

                if ($reference === '') {
                    BillingRules::fail('reference', 'reference');
                }

                $row->update(['status' => 'paid', 'paid_at' => now(), 'payment_reference' => mb_substr($reference, 0, 100)]);
            } else {
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($reason === '') {
                    BillingRules::fail('reason', 'reason');
                }

                if (Invoice::query()->where('source_id', $row->id)->where('status', '!=', 'void')->exists()) {
                    BillingRules::fail('reason', 'has_adjustments');
                }

                $row->update(['status' => 'void', 'void_reason' => mb_substr($reason, 0, 500), 'regular_key' => null]);
            }

            $this->audit->record('billing.invoice.'.['review' => 'reviewed', 'submit' => 'submitted', 'issue' => 'issued', 'paid' => 'paid', 'void' => 'void'][$step], actor: $actor, object: $row, critical: true);
            $result = $row->fresh();
        });

        return $result;
    }

    /** Nomor urut per tahun; baris urutan dikunci. Format sementara (TODO-DEC-09). */
    private function nextNumber(): string
    {
        $year = (int) substr(BusinessDate::today(), 0, 4);
        DB::table('bil_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        $last = (int) DB::table('bil_sequences')->where('year', $year)->lockForUpdate()->value('last_number') + 1;
        DB::table('bil_sequences')->where('year', $year)->update(['last_number' => $last]);

        return strtr((string) $this->parameters->get('bil.number_format'), ['{seq}' => str_pad((string) $last, 4, '0', STR_PAD_LEFT), '{month}' => substr(BusinessDate::today(), 5, 2), '{year}' => (string) $year]);
    }
}
