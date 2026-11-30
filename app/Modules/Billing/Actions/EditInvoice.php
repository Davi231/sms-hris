<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\BillingCalculator;
use App\Modules\Billing\BillingRules;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** BIL-002/003: hitung dari data tervalidasi, tambah dan cabut baris koreksi beralasan, dan konfirmasi tagihan manual. Setiap perubahan membatalkan reviu. */
class EditInvoice
{
    use Idempotent;

    public function __construct(private readonly BillingCalculator $calculator, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  step: calculate | add | remove | confirm */
    public function handle(User $actor, Invoice $invoice, string $step, array $data, string $idempotencyKey): ?Invoice
    {
        abort_unless(in_array($step, ['calculate', 'add', 'remove', 'confirm'], true), 404);
        Gate::forUser($actor)->authorize('BIL.manage', $invoice);
        $result = null;

        $this->once('bil.'.$step.'.'.$invoice->id.'.'.$idempotencyKey, function () use ($actor, $invoice, $step, $data, &$result) {
            $row = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! in_array($row->getAttribute('status'), Invoice::EDITABLE, true)) {
                BillingRules::fail('invoice', 'locked');
            }

            $issues = $row->issues;
            $manual = $row->manual_items;
            $manualNote = $step === 'confirm' ? $row->manual_note : null; // perubahan baris membatalkan konfirmasi

            if ($step === 'calculate') {
                if ($row->kind !== 'regular') {
                    BillingRules::fail('invoice', 'manual_only');
                }

                $outcome = $this->calculator->calculate($row);
                $row->lines()->where('source', 'calculated')->get()->each->delete();
                $issues = $outcome['issues'];
                $manual = $outcome['manual'] ?: null;

                // Ada masalah: tidak menyimpan sebagian angka.
                if ($issues === []) {
                    foreach ($outcome['lines'] as $line) {
                        $row->lines()->create($line + ['created_by' => $actor->getKey()]);
                    }
                }
            } elseif ($step === 'add') {
                $description = trim((string) ($data['description'] ?? ''));
                $reason = trim((string) ($data['reason'] ?? ''));
                $quantity = trim((string) ($data['quantity'] ?? ''));

                if ($description === '' || $reason === '' || ! preg_match('/^-?\d{1,6}$/', $quantity) || (int) $quantity === 0) {
                    BillingRules::fail('description', 'line');
                }

                $rate = BillingRules::money($data['rate'] ?? null, 'rate');
                $row->lines()->create(['description' => mb_substr($description, 0, 200), 'unit' => 'adjustment', 'quantity' => (int) $quantity, 'rate' => $rate, 'amount' => (int) $quantity * $rate,
                    'source' => 'adjustment', 'reason' => mb_substr($reason, 0, 500), 'created_by' => $actor->getKey()]);
            } elseif ($step === 'confirm') {
                $reason = trim((string) ($data['reason'] ?? ''));

                if (! $row->awaitsManualEntry() || ! $row->lines()->where('source', 'adjustment')->exists()) {
                    BillingRules::fail('reason', 'confirm_line');
                }

                if ($reason === '') {
                    BillingRules::fail('reason', 'reason');
                }

                $manualNote = mb_substr($reason, 0, 500);
            } else {
                InvoiceLine::query()->where('invoice_id', $row->id)->where('source', 'adjustment')->findOrFail((int) ($data['line_id'] ?? 0))->delete();
            }

            $total = (int) $row->lines()->sum('amount');
            // Siap direviu: ada rincian, tanpa masalah, tagihan manual sudah dikonfirmasi, dan bulan reguler sudah berakhir.
            $ready = $row->lines()->exists() && ($issues === null || $issues === []) && (($manual ?? []) === [] || $manualNote !== null)
                && ($row->kind !== 'regular' || $row->period_end->toDateString() < BusinessDate::today());
            $row->update(['issues' => $issues, 'manual_items' => $manual, 'manual_note' => $manualNote, 'contributors' => $row->withContributor((int) $actor->getKey()), 'total' => $total, 'status' => $ready ? 'calculated' : 'draft', 'reviewed_by' => null, 'last_edited_by' => $actor->getKey(), 'version' => $row->version + 1]);
            $this->audit->record('billing.invoice.edited', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['step' => $step, 'formula' => BillingCalculator::FORMULA, 'total' => $total]);
            $result = $row;
        });

        return $result;
    }
}
