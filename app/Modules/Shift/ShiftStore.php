<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Shift\Models\ShiftEntry;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;

/** Penulisan draf, satu tempat (individu, massal, impor). Dipanggil di dalam transaksi setelah baris employee dikunci. */
class ShiftStore
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Seluruh versi satu tanggal, dikunci. @return Collection<int, ShiftEntry> */
    public function slot(int $employeeId, string $date): Collection
    {
        return ShiftEntry::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->orderBy('revision')->lockForUpdate()->get();
    }

    /**
     * Menyimpan kandidat sebagai draf tanggal itu: draf yang ada diubah di tempat, selain itu versi baru.
     *
     * @param  Collection<int, ShiftEntry>  $slot
     */
    public function draft(User $actor, ShiftEntry $candidate, Collection $slot): ShiftEntry
    {
        $row = $slot->firstWhere('state', 'draft');

        if ($row !== null) {
            $row->fill(collect($candidate->getAttributes())->except(['revision', 'state', 'created_by'])->all());
        } else {
            $row = $candidate;
            $row->fill(['revision' => (int) $slot->max('revision') + 1, 'created_by' => $actor->getKey()]);
        }

        $row->fill(['last_edited_by' => $actor->getKey()])->save();

        $this->audit->record('shift.draft.saved', actor: $actor, object: $row, version: $row->revision,
            metadata: ['employee' => $row->employee_id, 'date' => $row->work_date->toDateString(), 'kind' => $row->kind, 'shift' => $row->shift_code, 'source' => $row->source]);

        return $row->fresh();
    }

    public function discard(User $actor, ShiftEntry $row): ShiftEntry
    {
        $row->fill(['state' => 'discarded', 'last_edited_by' => $actor->getKey()])->save();
        $this->audit->record('shift.draft.discarded', actor: $actor, object: $row, version: $row->revision, metadata: ['employee' => $row->employee_id, 'date' => $row->work_date->toDateString()]);

        return $row->fresh();
    }
}
