<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Validation\ValidationException;

/** Membatalkan draf atau permintaan yang dikembalikan, dengan alasan. Yang sedang menunggu approval dibatalkan lewat menu Persetujuan; yang disetujui ditutup. */
class CancelManpowerRequest
{
    use Idempotent;

    public function __construct(private readonly ManpowerAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, ManpowerRequest $request, ?string $reason, string $idempotencyKey): ?ManpowerRequest
    {
        $this->access->authorizeWrite($actor, $request);

        $result = null;

        $this->once('man.cancel.'.$idempotencyKey, function () use ($actor, $request, $reason, &$result) {
            $locked = ManpowerRequest::query()->lockForUpdate()->findOrFail($request->id);
            $reason = ManpowerRules::reason($reason);
            $from = $locked->getAttribute('status');

            if (! in_array($from, ['draft', 'returned'], true)) {
                throw ValidationException::withMessages(['request' => __('man::man.errors.not_cancellable')]);
            }

            $locked->update(['status' => 'cancelled', 'close_reason' => $reason]);
            ManpowerChange::create(['request_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => $from, 'to' => 'cancelled'], 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.cancelled', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
