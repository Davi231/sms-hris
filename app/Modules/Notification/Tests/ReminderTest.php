<?php

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\ReminderRule;
use App\Modules\Notification\ReminderRunner;
use App\Modules\Notification\ReminderSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

/*
| NTF-003 / UAT-NTF: event yang sama tidak mengirim pengingat ganda tanpa aturan pengulangan.
*/

function reminderSource(User $recipient, Carbon $since): ReminderSource
{
    return new class($recipient, $since) implements ReminderSource
    {
        public function __construct(private User $recipient, private Carbon $since) {}

        public function key(): string
        {
            return 'test.pending';
        }

        public function candidates(): iterable
        {
            yield ['subject_type' => 'test', 'subject_id' => 7, 'recipient' => $this->recipient, 'since' => $this->since,
                'params' => ['type' => 'payroll.batch', 'request' => '01JABC'], 'link' => ['route' => 'inbox.index']];
        }
    };
}

function rule(array $attributes = []): ReminderRule
{
    return ReminderRule::create($attributes + ['event_key' => 'approval.task.reminder', 'source' => 'test.pending', 'after_minutes' => 60, 'repeat_minutes' => null, 'max_repeats' => 0, 'enabled' => true]);
}

it('does not remind before the waiting time has passed', function () {
    rule();
    $user = User::factory()->create();

    app(ReminderRunner::class)->run([reminderSource($user, now()->subMinutes(30))]);

    expect(InboxMessage::count())->toBe(0);
});

it('reminds once and never again when the rule has no repeat', function () {
    rule();
    $user = User::factory()->create();
    $source = reminderSource($user, now()->subMinutes(90));

    app(ReminderRunner::class)->run([$source]);
    app(ReminderRunner::class)->run([$source]);
    $this->travel(3)->days();
    app(ReminderRunner::class)->run([$source]);

    expect(InboxMessage::count())->toBe(1);
});

it('repeats only on the configured interval and up to the maximum', function () {
    rule(['repeat_minutes' => 120, 'max_repeats' => 2]);
    $user = User::factory()->create();
    $source = reminderSource($user, now()->subMinutes(90));

    app(ReminderRunner::class)->run([$source]);          // pengingat 1
    app(ReminderRunner::class)->run([$source]);          // belum waktunya
    expect(InboxMessage::count())->toBe(1);

    $this->travel(121)->minutes();
    app(ReminderRunner::class)->run([$source]);          // pengulangan 1
    $this->travel(121)->minutes();
    app(ReminderRunner::class)->run([$source]);          // pengulangan 2
    $this->travel(121)->minutes();
    app(ReminderRunner::class)->run([$source]);          // melewati batas

    expect(InboxMessage::count())->toBe(3);
});

it('is silent for disabled rules and for inactive recipients', function () {
    rule(['enabled' => false]);
    $user = User::factory()->create();
    app(ReminderRunner::class)->run([reminderSource($user, now()->subDay())]);

    rule(['event_key' => 'approval.task.reminder', 'source' => 'test.pending', 'enabled' => true]);
    app(ReminderRunner::class)->run([reminderSource(User::factory()->status('inactive')->create(), now()->subDay())]);

    expect(InboxMessage::count())->toBe(0);
});

it('runs from the artisan command for every registered source', function () {
    rule();

    expect(Artisan::call('notifications:send-reminders'))->toBe(0);
});
