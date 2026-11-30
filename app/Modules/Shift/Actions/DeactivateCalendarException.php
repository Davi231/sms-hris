<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Validation\ValidationException;

/** SHF-005. Nonaktif dengan alasan; tidak dihapus dan jadwal yang sudah dibuat tidak berubah. */
class DeactivateCalendarException
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, ShiftCalendarException $record, ?string $reason, string $idempotencyKey): ?ShiftCalendarException
    {
        $this->access->authorizeAny($actor, ShiftAccess::CONFIGURE, $this->access->siteSubject($record->site_id));

        $result = null;

        $this->once('shf.exception.off.'.$idempotencyKey, function () use ($actor, $record, $reason, &$result) {
            $row = ShiftCalendarException::query()->lockForUpdate()->findOrFail($record->id);
            $reason = ShiftRules::reason($reason);

            if ($row->status !== 'active') {
                throw ValidationException::withMessages(['status' => __('shf::shf.errors.inactive')]);
            }

            $row->fill(['status' => 'inactive', 'deactivated_at' => now(), 'deactivation_reason' => $reason, 'last_edited_by' => $actor->getKey()])->save();
            $this->audit->record('shift.exception.deactivated', actor: $actor, object: $row, metadata: ['reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }
}
