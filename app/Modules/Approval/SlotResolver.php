<?php

namespace App\Modules\Approval;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;

/**
 * Menentukan slot yang boleh diisi seseorang pada posisi saat ini (dipakai engine dan inbox tugas, satu aturan):
 *  1. langsung: memegang permission langkah + scope transaksi (AccessEvaluator: akun aktif, scope, self-approval);
 *  2. delegasi: delegator berhak, delegasi aktif pada periode dan jenis transaksi;
 *  3. fallback resmi: hanya bila TIDAK ADA approver aktif yang berhak untuk slot itu. Tidak pernah auto-approve.
 */
class SlotResolver
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly ApproverDirectory $directory) {}

    /** @return array{0: array<string, mixed>, 1: ?int, 2: bool}|null [langkah, atas nama (delegator), lewat fallback] */
    public function resolve(ApprovalRequest $request, User $actor): ?array
    {
        $filled = ApprovalDecision::query()->where('request_id', $request->id)->where('position', $request->current_position)->where('decision', 'approve')->pluck('slot')->all();
        $open = array_values(array_filter($request->stepsAt($request->current_position), fn ($s) => ! in_array($s['slot'], $filled, true)));
        $object = new SimulatedResource($request->scopeAttributes(), $request->requester_id, 'in_review');

        foreach ($open as $step) {
            if ($this->evaluator->simulate($actor, $step['permission'], $object)->allowed) {
                return [$step, null, false];
            }
        }

        $delegations = ApprovalDelegation::query()->where('delegate_id', $actor->getKey())->where('status', 'active')->effectiveOn(BusinessDate::now())->with('delegator')->get()
            ->filter(fn ($d) => in_array($request->transaction_type, $d->transaction_types ?? [], true));

        foreach ($open as $step) {
            foreach ($delegations as $delegation) {
                if ($delegation->delegator && $this->evaluator->simulate($delegation->delegator, $step['permission'], $object, null, ['ignore_mfa' => true])->allowed) {
                    return [$step, $delegation->delegator_id, false];
                }
            }
        }

        foreach ($open as $step) {
            if ($this->directory->eligible($step['permission'], $object)->isEmpty()
                && $this->evaluator->simulate($actor, $step['fallback_permission'], $object)->allowed) {
                return [$step, null, true];
            }
        }

        return null;
    }
}
