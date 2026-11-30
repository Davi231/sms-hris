<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Manpower\FillReader;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Validation\ValidationException;

/** Melepas tautan (salah tautan) dengan alasan; baris tidak dihapus. Ditolak bila permintaan sudah ditutup atau penempatan itu punya penggantian. */
class UnlinkFill
{
    use Idempotent;

    public function __construct(private readonly ManpowerAccess $access, private readonly FillReader $fills, private readonly AuditLogger $audit) {}

    public function handle(User $actor, ManpowerFill $link, ?string $reason, string $idempotencyKey): ?ManpowerFill
    {
        $this->access->authorizeWrite($actor, $link->request);

        $result = null;

        $this->once('man.unlink.'.$idempotencyKey, function () use ($actor, $link, $reason, &$result) {
            $request = ManpowerRequest::query()->lockForUpdate()->findOrFail($link->request_id);
            $row = ManpowerFill::query()->lockForUpdate()->findOrFail($link->id);
            $reason = ManpowerRules::reason($reason);

            if ($row->unlinked_at !== null || $request->getAttribute('status') !== 'approved' || in_array($row->assignment_id, $this->fills->replaced($request), true)) {
                throw ValidationException::withMessages(['assignment_id' => __('man::man.errors.not_unlinkable')]);
            }

            $row->update(['unlinked_at' => now(), 'unlinked_by' => $actor->getKey(), 'unlink_reason' => $reason]);
            ManpowerChange::create(['request_id' => $request->id, 'kind' => 'unlinked', 'summary' => ['assignment' => $row->assignment_id], 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.unlinked', actor: $actor, object: $request, critical: true, metadata: ['assignment' => $row->assignment_id, 'reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }
}
