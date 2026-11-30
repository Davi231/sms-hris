<?php

namespace App\Modules\Approval;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\SimulatedResource;

/**
 * Aturan objek untuk pengajuan (satu tempat): siapa boleh MELIHAT (selain itu 404), siapa punya tugas, siapa boleh membatalkan.
 * Boleh melihat = pemohon, peserta keputusan, pemegang tugas (langsung/delegasi/fallback), atau APR.history dalam scope.
 */
class RequestAccess
{
    public function __construct(private readonly SlotResolver $slots, private readonly AccessEvaluator $evaluator) {}

    public function canView(User $user, ApprovalRequest $request): bool
    {
        if ($request->requester_id === $user->getKey()) {
            return true;
        }

        if (ApprovalDecision::query()->where('request_id', $request->id)->where(fn ($q) => $q->where('actor_id', $user->getKey())->orWhere('on_behalf_of', $user->getKey()))->exists()) {
            return true;
        }

        if ($this->task($user, $request) !== null) {
            return true;
        }

        return $this->evaluator->simulate($user, 'APR.history', $this->object($request))->allowed;
    }

    /** @return array{step: array<string, mixed>, on_behalf_of: ?int, via: string}|null */
    public function task(User $user, ApprovalRequest $request): ?array
    {
        if (! $request->isOpen()) {
            return null;
        }

        if ($request->requester_id === $user->getKey() && ($request->workflow_snapshot['workflow']['separation_of_duties'] ?? true)) {
            return null;
        }

        $match = $this->slots->resolve($request, $user);

        return $match === null ? null : ['step' => $match[0], 'on_behalf_of' => $match[1], 'via' => $match[2] ? 'fallback' : ($match[1] !== null ? 'delegated' : 'direct')];
    }

    public function canCancel(User $user, ApprovalRequest $request): bool
    {
        return $request->isOpen() && ($request->requester_id === $user->getKey() || $this->evaluator->simulate($user, 'APR.cancel', $this->object($request))->allowed);
    }

    public function canSeeHistory(User $user, ApprovalRequest $request): bool
    {
        return $this->evaluator->simulate($user, 'APR.history', $this->object($request))->allowed;
    }

    private function object(ApprovalRequest $request): SimulatedResource
    {
        return new SimulatedResource($request->scopeAttributes(), $request->requester_id, $request->status);
    }
}
