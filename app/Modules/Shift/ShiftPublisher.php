<?php

namespace App\Modules\Shift;

use App\Modules\Employee\Models\Employee;
use App\Modules\Notification\Notifier;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPublication;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;

/** Pemeriksaan dan penerbitan sekumpulan baris (publikasi langsung dan koreksi yang disetujui). */
class ShiftPublisher
{
    public function __construct(private readonly ShiftRules $rules, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    /**
     * EX-SHF: baris yang melanggar diblokir bersama alasannya; sisanya diperiksa ulang sampai stabil. Semua pelanggar satu putaran dikeluarkan
     * sekaligus, sehingga dua draf yang saling bentrok sama-sama diblokir.
     *
     * @param  Collection<int, ShiftEntry>  $drafts
     * @return array{ready: Collection<int, ShiftEntry>, blocked: list<array{entry: ShiftEntry, errors: list<string>}>}
     */
    public function split(Collection $drafts): array
    {
        $ready = $drafts->values();
        $blocked = [];

        do {
            $found = [];

            foreach ($ready as $entry) {
                if (($errors = $this->rules->errors($entry, $ready)) !== []) {
                    $found[$entry->id] = ['entry' => $entry, 'errors' => array_values($errors)];
                }
            }

            $blocked = [...$blocked, ...array_values($found)];
            $ready = $ready->reject(fn (ShiftEntry $e) => isset($found[$e->id]))->values();
        } while ($found !== []);

        return ['ready' => $ready, 'blocked' => $blocked];
    }

    /**
     * Dipanggil di dalam transaksi, dengan baris employee sudah dikunci dan baris sudah lolos `split()`.
     *
     * @param  Collection<int, ShiftEntry>  $rows
     */
    public function publish(Collection $rows, ?int $actorId, ?ShiftCorrection $correction = null): ShiftPublication
    {
        $publication = ShiftPublication::create([
            'actor_id' => $actorId, 'from_date' => $rows->min('work_date'), 'to_date' => $rows->max('work_date'), 'entry_count' => $rows->count(),
            'correction_id' => $correction?->id, 'published_at' => now(),
        ]);

        foreach ($rows as $row) {
            ShiftEntry::query()->where('employee_id', $row->employee_id)->whereDate('work_date', $row->work_date)->where('state', 'published')->lockForUpdate()->get()
                ->each(fn (ShiftEntry $old) => $old->fill(['state' => 'superseded', 'superseded_at' => now()])->save());
            $row->fill(['state' => 'published', 'publication_id' => $publication->id, 'published_by' => $actorId, 'published_at' => now()])->save();
        }

        $this->audit->record('shift.published', actor: $actorId, object: $publication, critical: true,
            metadata: ['entries' => $rows->pluck('id')->all(), 'from' => $publication->from_date->toDateString(), 'to' => $publication->to_date->toDateString(), 'correction' => $correction?->id]);
        $this->notify($rows, $publication);

        return $publication;
    }

    /** SHF-004: tiap karyawan berakun diberi tahu sekali, tanpa rincian jadwal. @param Collection<int, ShiftEntry> $rows */
    private function notify(Collection $rows, ShiftPublication $publication): void
    {
        $users = Employee::query()->whereIn('id', $rows->pluck('employee_id')->unique())->whereNotNull('user_id')->pluck('user_id', 'id');

        foreach ($rows->groupBy('employee_id') as $employeeId => $own) {
            if ($users->has($employeeId)) {
                $this->notifier->notify('shf.schedule.published', [(int) $users[$employeeId]], ['count' => $own->count()], ['route' => 'shf.mine'], 'shf.publication.'.$publication->id);
            }
        }
    }
}
