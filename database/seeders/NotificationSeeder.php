<?php

namespace Database\Seeders;

use App\Modules\Notification\Models\ReminderRule;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
{
    /**
     * Aturan pengingat bawaan. TODO-DEC-08: waktu tunggu dan pengulangan adalah nilai operasional sementara;
     * SLA approval belum diputuskan client.
     */
    public function run(): void
    {
        ReminderRule::firstOrCreate(['event_key' => 'approval.task.reminder', 'source' => 'approval.pending'], [
            'after_minutes' => 24 * 60, 'repeat_minutes' => 24 * 60, 'max_repeats' => 2, 'enabled' => true,
        ]);
    }
}
