<?php

namespace App\Modules\Contract\Actions;

use App\Models\User;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\Models\Contract;
use App\Modules\Notification\Notifier;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** CTR-005: kirim, catat tanda tangan beserta bukti, akhiri, atau batalkan. Signed hanya dari bukti. */
class ProgressContract
{
    use Idempotent;

    public function __construct(private readonly PrivateFiles $files, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    /** send | sign | terminate | cancel => [izin, status asal] */
    public const STEPS = ['send' => ['CTR.update', ['approved']], 'sign' => ['CTR.update', ['sent']], 'terminate' => ['CTR.approve', ['sent', 'signed']], 'cancel' => ['CTR.update', ['generated', 'returned', 'approved']]];

    /** @param array{signed_on?: mixed, evidence?: ?UploadedFile, reason?: mixed, terminated_on?: mixed} $data */
    public function handle(User $actor, Contract $contract, string $step, array $data, string $idempotencyKey): ?Contract
    {
        [$permission, $from] = self::STEPS[$step] ?? abort(404);
        // Izin approve diperiksa terhadap scope saja: statusnya bukan "menunggu keputusan".
        Gate::forUser($actor)->authorize($permission, new SimulatedResource($contract->scopeAttributes()));

        $result = null;
        $stored = null;

        try {
            $this->once('ctr.step.'.$idempotencyKey, function () use ($actor, $contract, $step, $from, $data, &$result, &$stored) {
                $locked = Contract::query()->lockForUpdate()->findOrFail($contract->id);

                if (! in_array($locked->getAttribute('status'), $from, true)) {
                    ContractAccess::fail('contract', 'status');
                }

                $reason = trim((string) ($data['reason'] ?? ''));

                if (in_array($step, ['terminate', 'cancel'], true) && $reason === '') {
                    ContractAccess::fail('reason', 'reason');
                }

                if ($step === 'send') {
                    $locked->update(['status' => 'sent', 'sent_at' => now()]);

                    if ($locked->employee->user_id !== null) {
                        $this->notifier->notify('ctr.contract.sent', [$locked->employee->user_id], [], ['route' => 'ctr.mine'], 'ctr.sent.'.$locked->id);
                    }
                } elseif ($step === 'sign') {
                    $signed = ShiftRules::date($data['signed_on'] ?? null, 'signed_on');

                    if ($signed > BusinessDate::today()) {
                        ContractAccess::fail('signed_on', 'dates');
                    }

                    $stored = $this->files->evidence($data['evidence'] ?? null, 'evidence', 'signed', 'contract');
                    $locked->update(['status' => 'signed', 'signed_on' => $signed, 'evidence_path' => $stored['path'], 'evidence_mime' => $stored['mime']]);
                } elseif ($step === 'terminate') {
                    $locked->update(['status' => 'terminated', 'terminated_on' => ShiftRules::date($data['terminated_on'] ?? null, 'terminated_on'), 'reason' => mb_substr($reason, 0, 500)]);
                } else {
                    $locked->update(['status' => 'cancelled', 'reason' => mb_substr($reason, 0, 500)]);
                }

                $this->audit->record('contract.document.'.$step, actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason ?: null]);
                $result = $locked->fresh();
            });
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null, 'contract');

            throw $e;
        }

        return $result;
    }
}
