<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftStore;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Validation\ValidationException;

/** Membuang draf yang belum diajukan. Catatannya tetap ada. */
class DiscardShiftDraft
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly ShiftStore $store) {}

    public function handle(User $actor, ShiftEntry $entry, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftEntry
    {
        $this->access->authorizeAny($actor, ShiftAccess::WRITE, $entry);

        $result = null;

        $this->once('shf.discard.'.$idempotencyKey, function () use ($actor, $entry, $expectedVersion, &$result) {
            Employee::query()->lockForUpdate()->find($entry->employee_id);
            $slot = $this->store->slot($entry->employee_id, $entry->work_date->toDateString());
            RecordVersion::assert($expectedVersion, $slot);
            $row = $slot->firstWhere('id', $entry->id);

            if ($row?->state !== 'draft') {
                throw ValidationException::withMessages(['entry' => __('shf::shf.errors.not_draft')]);
            }

            $result = $this->store->discard($actor, $row);
        });

        return $result;
    }
}
