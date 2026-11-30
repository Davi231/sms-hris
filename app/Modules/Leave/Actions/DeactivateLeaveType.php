<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Nonaktif dengan alasan: tidak menerima saldo atau permintaan baru; data lama tetap. */
class DeactivateLeaveType
{
    use Idempotent;

    public function __construct(private readonly LeaveAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, LeaveType $type, ?string $reason, string $idempotencyKey): ?LeaveType
    {
        Gate::forUser($actor)->authorize('LEV.update', $this->access->company());

        $result = null;

        $this->once('lev.type.off.'.$idempotencyKey, function () use ($actor, $type, $reason, &$result) {
            $row = LeaveType::query()->lockForUpdate()->findOrFail($type->id);
            $reason = trim((string) $reason);

            if ($reason === '' || $row->status !== 'active') {
                throw ValidationException::withMessages([$reason === '' ? 'reason' : 'type' => __($reason === '' ? 'lev::lev.errors.reason_required' : 'lev::lev.errors.inactive')]);
            }

            $row->fill(['status' => 'inactive', 'deactivated_at' => now(), 'deactivation_reason' => mb_substr($reason, 0, 500), 'last_edited_by' => $actor->getKey()])->save();
            $this->audit->record('leave.type.deactivated', actor: $actor, object: $row, critical: true, metadata: ['reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }
}
