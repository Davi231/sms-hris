<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-MAN: Approved/terisi → Closed dengan alasan (MAN.manage). Penautan dan riwayat tetap ada; penggantian masih dapat dibuat dari permintaan yang ditutup. */
class CloseManpowerRequest
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, ManpowerRequest $request, ?string $reason, string $idempotencyKey): ?ManpowerRequest
    {
        Gate::forUser($actor)->authorize('MAN.manage', $request);

        $result = null;

        $this->once('man.close.'.$idempotencyKey, function () use ($actor, $request, $reason, &$result) {
            $locked = ManpowerRequest::query()->lockForUpdate()->findOrFail($request->id);
            $reason = ManpowerRules::reason($reason);

            if ($locked->getAttribute('status') !== 'approved') {
                throw ValidationException::withMessages(['request' => __('man::man.errors.not_closable')]);
            }

            $locked->update(['status' => 'closed', 'closed_at' => now(), 'close_reason' => $reason]);
            ManpowerChange::create(['request_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => 'approved', 'to' => 'closed'], 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.closed', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
