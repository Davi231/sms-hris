<?php

namespace App\Modules\Notification;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Sumber kandidat pengingat (APR: tugas approval tertunda; kelak kontrak, shift, tiket). Modul pemilik yang
 * menyediakannya dan mendaftarkannya dengan tag `ntf.reminder_sources`.
 */
interface ReminderSource
{
    /** Cocok dengan reminder_rules.source. */
    public function key(): string;

    /**
     * @return iterable<array{subject_type: string, subject_id: int, recipient: User, since: CarbonInterface, params: array<string, mixed>, link?: array{route: string, params?: array<string, mixed>}}>
     */
    public function candidates(): iterable;
}
