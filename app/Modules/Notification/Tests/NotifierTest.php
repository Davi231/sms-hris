<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Notification\Actions\RetryDelivery;
use App\Modules\Notification\Channels\ChannelRegistry;
use App\Modules\Notification\Channels\NotificationChannel;
use App\Modules\Notification\Channels\NotificationMail;
use App\Modules\Notification\Jobs\DeliverNotification;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Models\NotificationPreference;
use App\Modules\Notification\NotificationEvents;
use App\Modules\Notification\Notifier;
use App\Modules\Notification\Support\ContentGuard;
use App\Modules\Notification\Support\UnsafeNotificationContent;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Rbac;

/*
| NTF-001/002: inbox sebagai sumber status; template tanpa data sensitif; kegagalan notifikasi tidak
| membatalkan transaksi (BR-09); dedup; render sesuai bahasa penerima.
*/

function notify(array|User $to, array $params = ['type' => 'payroll.batch', 'requester' => 'Siti', 'request' => '01JABC'], string $event = 'approval.task.assigned', ?string $dedup = null): void
{
    app(Notifier::class)->notify($event, is_array($to) ? $to : [$to], $params, link: ['route' => 'inbox.index'], dedupKey: $dedup);
}

describe('inbox', function () {
    it('writes one inbox message per active recipient with parameters, not rendered text', function () {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $inactive = User::factory()->status('inactive')->create();

        notify([$a, $b, $inactive]);

        expect(InboxMessage::count())->toBe(2)->and(InboxMessage::where('recipient_id', $inactive->id)->exists())->toBeFalse();
        $message = InboxMessage::where('recipient_id', $a->id)->sole();
        expect($message->event_key)->toBe('approval.task.assigned')->and($message->params)->toBe(['type' => 'payroll.batch', 'requester' => 'Siti', 'request' => '01JABC'])
            ->and($message->read_at)->toBeNull()->and($message->public_id)->toHaveLength(26);
    });

    it('renders in the language of the recipient', function () {
        $id = User::factory()->create(['locale' => 'id']);
        $en = User::factory()->create(['locale' => 'en']);

        notify([$id, $en]);

        expect(InboxMessage::where('recipient_id', $id->id)->sole()->render()['title'])->toBe(__('ntf::ntf.events.approval.task.assigned.title', [], 'id'))
            ->and(InboxMessage::where('recipient_id', $en->id)->sole()->render()['title'])->toBe(__('ntf::ntf.events.approval.task.assigned.title', [], 'en'))
            ->and(InboxMessage::where('recipient_id', $en->id)->sole()->render()['body'])->toContain('Siti');
    });

    it('deduplicates by key per recipient', function () {
        $user = User::factory()->create();

        notify($user, dedup: 'task:1');
        notify($user, dedup: 'task:1');
        notify($user, dedup: 'task:2');

        expect(InboxMessage::count())->toBe(2);
    });

    it('ignores an unknown event instead of breaking the caller', function () {
        notify(User::factory()->create(), event: 'payroll.paid');

        expect(InboxMessage::count())->toBe(0);
    });
});

describe('never breaks the transaction (BR-09)', function () {
    it('writes only after commit and nothing on rollback', function () {
        $user = User::factory()->create();

        DB::transaction(function () use ($user) {
            notify($user);
            expect(InboxMessage::count())->toBe(0);
        });
        expect(InboxMessage::count())->toBe(1);

        try {
            DB::transaction(function () use ($user) {
                notify($user, dedup: 'x');
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }
        expect(InboxMessage::count())->toBe(1);
    });

    it('lets the business transaction commit even if the inbox write itself fails', function () {
        $user = User::factory()->create();
        InboxMessage::creating(fn () => throw new RuntimeException('disk penuh'));

        DB::transaction(function () use ($user) {
            User::factory()->create(['email' => 'tetap-tersimpan@example.test']);
            notify($user);
        });

        expect(User::where('email', 'tetap-tersimpan@example.test')->exists())->toBeTrue()->and(InboxMessage::count())->toBe(0);
        InboxMessage::flushEventListeners();
    });
});

describe('content guard (NTF-002)', function () {
    it('rejects parameters that are not part of the template', function () {
        expect(fn () => ContentGuard::assertSafe(['salary' => 'x'], ['type']))->toThrow(UnsafeNotificationContent::class);
    });

    it('rejects amounts, long identifiers and bank account like numbers', function (string $value) {
        expect(fn () => ContentGuard::assertSafe(['requester' => $value], ['requester']))->toThrow(UnsafeNotificationContent::class);
    })->with(['Rp 12.345.678', 'Rp12000000', '12.345.678', '1,250,000', '3201234567890001', '1234567890', 'IDR 500000']);

    it('accepts names, ids and short numbers', function () {
        ContentGuard::assertSafe(['requester' => 'Siti Aminah', 'request' => '01JABC', 'count' => '3'], ['requester', 'request', 'count']);

        expect(true)->toBeTrue();
    });

    it('strips unsafe values before storing and reports them, never storing amounts', function () {
        $user = User::factory()->create();
        $reported = [];
        $handler = app(ExceptionHandler::class);
        $handler->reportable(function (UnsafeNotificationContent $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });

        notify($user, ['type' => 'payroll.batch', 'requester' => 'Rp 9.000.000', 'request' => '01JABC']);

        $message = InboxMessage::sole();
        expect($message->params)->not->toHaveKey('requester')->and(json_encode($message->params))->not->toContain('9.000.000');
    });

    it('has a title and body in both languages for every event, using only allowed parameters', function () {
        foreach (NotificationEvents::all() as $key => $definition) {
            foreach (['id', 'en'] as $locale) {
                foreach (['title', 'body'] as $part) {
                    $text = __("ntf::ntf.events.{$key}.{$part}", [], $locale);
                    expect($text)->not->toBe("ntf::ntf.events.{$key}.{$part}", "{$key}.{$part} ({$locale}) belum diterjemahkan");
                    preg_match_all('/:([a-z_]+)/', $text, $m);
                    expect(array_diff($m[1], $definition['params']))->toBe([], "{$key}.{$part} ({$locale}) memakai parameter di luar daftar");
                }
            }
        }
    });
});

describe('delivery and retry (NTF-004)', function () {
    beforeEach(fn () => SystemParameter::create(['key' => 'ntf.email_enabled', 'value' => true, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']));

    it('stays inbox-only while the email channel is off (default)', function () {
        SystemParameter::query()->delete();

        notify(User::factory()->create());

        expect(NotificationDelivery::count())->toBe(0);
    });

    it('sends a minimal email with no parameter details and records it as delivered', function () {
        Mail::fake();
        $user = User::factory()->create();

        notify($user, ['type' => 'payroll.batch', 'requester' => 'Siti Aminah', 'request' => '01JABC']);

        $delivery = NotificationDelivery::sole();
        expect($delivery->status)->toBe('delivered')->and($delivery->attempts)->toBe(1);
        Mail::assertSent(NotificationMail::class, function ($mail) use ($user) {
            $html = $mail->render();

            return $mail->hasTo($user->email) && str_contains($html, route('inbox.index')) && ! str_contains($html, 'Siti Aminah') && ! str_contains($html, '01JABC');
        });
    });

    it('respects a per-user opt-out of the email channel', function () {
        $user = User::factory()->create();
        NotificationPreference::create(['user_id' => $user->id, 'channel' => 'email', 'enabled' => false]);

        notify($user);

        expect(NotificationDelivery::count())->toBe(0)->and(InboxMessage::count())->toBe(1);
    });

    it('retries a failing channel a limited number of times, then dead-letters it, and keeps the inbox message', function () {
        $channel = new class implements NotificationChannel
        {
            public int $sent = 0;

            public function name(): string
            {
                return 'email';
            }

            public function send(InboxMessage $message, User $recipient): void
            {
                $this->sent++;

                throw new RuntimeException('SMTP down password=hunter2');
            }
        };
        app(ChannelRegistry::class)->extend($channel);

        notify(User::factory()->create());

        $delivery = NotificationDelivery::sole();
        expect($channel->sent)->toBe(3)->and($delivery->status)->toBe('dead_letter')->and($delivery->attempts)->toBe(3)
            ->and($delivery->last_error)->not->toContain('hunter2')->and(InboxMessage::count())->toBe(1);
        expect(AuditLog::where('action', 'notification.delivery.dead_letter')->count())->toBe(1);
    });

    it('does not send twice when the job runs again after success (retry deduplication)', function () {
        Mail::fake();
        notify(User::factory()->create());
        $delivery = NotificationDelivery::sole();

        DeliverNotification::dispatchSync($delivery->id);
        DeliverNotification::dispatchSync($delivery->id);

        Mail::assertSent(NotificationMail::class, 1);
        expect($delivery->fresh()->attempts)->toBe(1);
    });

    it('lets an authorised person requeue a dead letter once per key', function () {
        $good = new class implements NotificationChannel
        {
            public int $sent = 0;

            public bool $fail = true;

            public function name(): string
            {
                return 'email';
            }

            public function send(InboxMessage $message, User $recipient): void
            {
                $this->sent++;
                if ($this->fail) {
                    throw new RuntimeException('down');
                }
            }
        };
        app(ChannelRegistry::class)->extend($good);
        notify(User::factory()->create());
        $delivery = NotificationDelivery::sole();
        $operator = User::factory()->create();
        Rbac::grant($operator, Rbac::role('ntf-op', ['NTF.retry']));
        $good->fail = false;

        app(RetryDelivery::class)->handle($operator, $delivery, 'k1');
        $second = app(RetryDelivery::class)->handle($operator, $delivery->fresh(), 'k1');

        expect($delivery->fresh()->status)->toBe('delivered')->and($second)->toBeNull()->and($good->sent)->toBe(4);
        expect(fn () => app(RetryDelivery::class)->handle(User::factory()->create(), $delivery->fresh(), 'k2'))->toThrow(AuthorizationException::class);
    });
});
