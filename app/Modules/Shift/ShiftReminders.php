<?php

namespace App\Modules\Shift;

use App\Modules\Notification\ReminderSource;
use App\Modules\Shift\Models\ShiftEntry;

/**
 * NTF-003: sumber pengingat shift. Tidak ada aturan bawaan (mati) sampai diaktifkan di Notifikasi. TODO-DEC-02: acuan 24 jam sebelum mulai;
 * `after_minutes` pada aturan dihitung dari acuan itu.
 */
class ShiftReminders implements ReminderSource
{
    public function key(): string
    {
        return 'shf.shift';
    }

    public function candidates(): iterable
    {
        $rows = ShiftEntry::query()->where('state', 'published')->where('kind', 'shift')->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDays(7))
            ->with('employee.user')->orderBy('starts_at')->lazy(200);

        foreach ($rows as $row) {
            if (($user = $row->employee?->user) !== null) {
                yield ['subject_type' => ShiftEntry::class, 'subject_id' => $row->id, 'recipient' => $user, 'since' => $row->starts_at->copy()->subDay(), 'params' => [], 'link' => ['route' => 'shf.mine']];
            }
        }
    }
}
