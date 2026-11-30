<?php

use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\ReminderRule;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ShiftFixtures as F;

/*
| NTF-003 pengingat shift: mati sampai aturan dibuat; memakai jadwal terbit milik karyawan berakun, 24 jam sebelum mulai (TODO-DEC-02).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
    $this->user = F::portalUser();
    $employee = AssignmentFixtures::employee();
    $employee->update(['user_id' => $this->user->id]);
    $this->placement = F::placed(null, $employee);
});

afterEach(fn () => Carbon::setTestNow());

it('reminds once about a published shift that starts within a day, only after a rule is enabled', function () {
    F::published($this->placement, 1); // mulai 3 Nov 08.00 WIB
    F::published($this->placement, 3);
    F::draft($this->placement, 2);
    $sent = fn () => InboxMessage::where('event_key', 'shf.shift.reminder')->where('recipient_id', $this->user->id)->count();
    $run = fn () => $this->artisan('notifications:send-reminders')->assertSuccessful()->run();

    Carbon::setTestNow('2026-11-02 02:00:00');
    $run();
    expect($sent())->toBe(0);

    ReminderRule::create(['event_key' => 'shf.shift.reminder', 'source' => 'shf.shift', 'after_minutes' => 0, 'repeat_minutes' => null, 'max_repeats' => 0, 'enabled' => true]);
    Carbon::setTestNow('2026-11-02 00:00:00'); // masih lebih dari 24 jam
    $run();
    expect($sent())->toBe(0);

    Carbon::setTestNow('2026-11-02 02:00:00'); // 23 jam sebelum mulai
    $run();
    $run();
    expect($sent())->toBe(1);
});
