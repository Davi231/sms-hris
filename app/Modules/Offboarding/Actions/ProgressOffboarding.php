<?php

namespace App\Modules\Offboarding\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Offboarding\AccessRevocation;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Offboarding\OffboardingChecklist;
use App\Modules\Offboarding\OffboardingRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/** OFF-002..004: checklist, pencabutan akses, penyelesaian akhir (dikirim ke payroll dan direviu orang lain), selesai, arsip, dan pembatalan. */
class ProgressOffboarding
{
    use Idempotent;

    public function __construct(private readonly OffboardingChecklist $checklist, private readonly AccessRevocation $revocation, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    /** langkah => [izin, status asal] */
    public const STEPS = [
        'refresh' => ['OFF.update', ['clearance', 'settlement']],
        'item' => ['OFF.update', ['clearance', 'settlement']],
        'waive' => ['OFF.approve', ['clearance', 'settlement']],
        'revoke' => ['OFF.update', ['clearance', 'settlement']],
        'send' => ['OFF.update', ['clearance']],
        'review' => ['OFF.settle', ['settlement']],
        'complete' => ['OFF.update', ['settlement']],
        'archive' => ['OFF.update', ['offboarded']],
        'cancel' => ['OFF.update', ['returned', 'in_review', 'clearance', 'settlement']],
    ];

    /** @param array<string, mixed> $data  item_id, note, reference */
    public function handle(User $actor, OffboardingCase $case, string $step, array $data, string $idempotencyKey): ?OffboardingCase
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        [$permission, $from] = self::STEPS[$step];
        // Pengecualian butir terjadi sesudah persetujuan final: izin persetujuan dinilai menurut scope saja (bukan status transaksi).
        Gate::forUser($actor)->authorize($permission, $permission === 'OFF.approve' ? new SimulatedResource($case->scopeAttributes()) : $case);

        if ((int) $case->employee->user_id === (int) $actor->getKey()) {
            throw new AuthorizationException(__('off::off.errors.self'));
        }

        $result = null;

        $this->once('off.'.$step.'.'.$case->id.'.'.$idempotencyKey, function () use ($actor, $case, $step, $from, $data, $idempotencyKey, &$result) {
            $row = OffboardingCase::query()->lockForUpdate()->findOrFail($case->id);
            $status = $row->getAttribute('status');
            $note = trim((string) ($data['note'] ?? ''));

            if (! in_array($status, $from, true)) {
                OffboardingRules::fail('note', 'status');
            }

            if (in_array($step, ['item', 'waive'], true)) {
                $item = $row->items()->findOrFail((int) ($data['item_id'] ?? 0));

                if ($step === 'item' && $item->kind !== 'manual') {
                    OffboardingRules::fail('note', 'automatic');
                }

                if ($step === 'waive' && $note === '') {
                    OffboardingRules::fail('note', 'reason');
                }

                $item->update(['status' => $step === 'item' ? 'done' : 'waived', 'note' => mb_substr($note, 0, 500) ?: null, 'done_by' => $actor->getKey(), 'done_at' => now()]);
            } elseif ($step === 'refresh') {
                $this->checklist->sync($row);
            } elseif ($step === 'revoke') {
                if (! $this->revocation->apply($row, $actor->getKey())) {
                    OffboardingRules::fail('note', 'not_due');
                }
            } elseif ($step === 'send') {
                if ($note === '') {
                    OffboardingRules::fail('note', 'settlement_note');
                }

                // Aset dan penyelesaian dilacak terpisah: pengiriman tidak menunggu checklist selesai.
                $row->update(['status' => 'settlement', 'settlement_status' => 'sent', 'settlement_note' => mb_substr($note, 0, 1000), 'settlement_sent_by' => $actor->getKey()]);
            } elseif ($step === 'review') {
                if ((int) $row->settlement_sent_by === (int) $actor->getKey() || (int) $row->created_by === (int) $actor->getKey()) {
                    throw new AuthorizationException(__('off::off.errors.separation'));
                }

                if ($row->settlement_status !== 'sent' || trim((string) ($data['reference'] ?? '')) === '') {
                    OffboardingRules::fail('reference', 'reference');
                }

                $row->update(['settlement_status' => 'reviewed', 'settlement_reviewed_by' => $actor->getKey(), 'settlement_reviewed_at' => now(), 'settlement_reference' => mb_substr(trim($data['reference']), 0, 100)]);
            } elseif ($step === 'complete') {
                $this->checklist->sync($row);

                if ($row->access_revoked_at === null || $row->settlement_status !== 'reviewed' || $row->items()->where('status', 'pending')->exists()) {
                    OffboardingRules::fail('note', 'incomplete');
                }

                $row->update(['status' => 'offboarded', 'offboarded_at' => now()]);
            } elseif ($step === 'archive') {
                $row->update(['status' => 'archived', 'archived_at' => now(), 'open_key' => null]);
            } else {
                if ($note === '') {
                    OffboardingRules::fail('note', 'reason');
                }

                if ($row->access_revoked_at !== null) {
                    OffboardingRules::fail('note', 'revoked');
                }

                if ($status === 'in_review') {
                    $approval = ApprovalRequest::query()->where('subject_type', OffboardingCase::class)->where('subject_id', $row->id)->latest('id')->firstOrFail();
                    $this->engine->cancel($approval, $actor, $note, 'off.withdraw.'.$row->id.'.'.$idempotencyKey);
                } else {
                    // Sesudah disetujui, pembatalan hanya oleh pemegang persetujuan.
                    if ($status !== 'returned') {
                        Gate::forUser($actor)->authorize('OFF.approve', new SimulatedResource($row->scopeAttributes()));
                    }

                    $row->update(['status' => 'cancelled', 'decision_note' => mb_substr($note, 0, 500), 'open_key' => null]);
                }
            }

            $this->audit->record('offboarding.case.progressed', actor: $actor, object: $row, critical: true, metadata: ['step' => $step]);
            $result = $row->fresh();
        });

        return $result;
    }
}
