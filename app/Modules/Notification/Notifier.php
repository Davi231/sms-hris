<?php

namespace App\Modules\Notification;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Notification\Jobs\DeliverNotification;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Models\NotificationPreference;
use App\Modules\Notification\Support\ContentGuard;
use App\Modules\Notification\Support\UnsafeNotificationContent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pintu tunggal notifikasi. Inbox adalah sumber status; kanal luar sekunder (BR-09).
 *
 * Jaminan: TIDAK PERNAH melempar ke pemanggil dan tidak menulis di dalam transaksi pemanggil. Penulisan dilakukan
 * setelah commit (bila transaksi dibatalkan, tidak ada notifikasi), dan semua kegagalan hanya dilaporkan ke log.
 * Isi disaring ContentGuard (tanpa nominal/dokumen sensitif); nilai tidak aman dibuang dan dilaporkan.
 */
class Notifier
{
    public function __construct(private readonly Parameters $parameters) {}

    /**
     * @param  iterable<User|int>  $recipients
     * @param  array<string, mixed>  $params
     * @param  array{route: string, params?: array<string, mixed>}|null  $link  nama rute tujuan (izin diperiksa rute itu sendiri)
     */
    public function notify(string $event, iterable $recipients, array $params = [], ?array $link = null, ?string $dedupKey = null): void
    {
        $definition = NotificationEvents::definition($event);

        if ($definition === null) {
            report(new UnsafeNotificationContent("Event notifikasi tidak terdaftar: {$event}"));

            return;
        }

        [$clean, $violations] = ContentGuard::sanitize($params, $definition['params']);
        foreach ($violations as $violation) {
            report(new UnsafeNotificationContent("{$event}: {$violation}"));
        }

        $ids = collect($recipients)->map(fn ($r) => $r instanceof User ? $r->getKey() : (int) $r)->unique()->values()->all();

        DB::afterCommit(function () use ($event, $definition, $ids, $clean, $link, $dedupKey) {
            foreach ($ids as $id) {
                try {
                    $this->deliverTo((int) $id, $event, $definition['channels'], $clean, $link, $dedupKey);
                } catch (Throwable $e) {
                    report($e); // satu penerima gagal tidak menghentikan yang lain dan tidak membatalkan transaksi
                }
            }
        });
    }

    /** @param list<string> $channels */
    private function deliverTo(int $recipientId, string $event, array $channels, array $params, ?array $link, ?string $dedupKey): void
    {
        $user = User::query()->find($recipientId);

        if ($user === null || ! $user->isActive()) {
            return;
        }

        if ($dedupKey !== null && InboxMessage::query()->where('recipient_id', $recipientId)->where('dedup_key', $dedupKey)->exists()) {
            return;
        }

        try {
            $message = InboxMessage::create([
                'public_id' => (string) Str::ulid(), 'recipient_id' => $recipientId, 'event_key' => $event, 'params' => $params ?: null,
                'link_route' => $link['route'] ?? null, 'link_params' => $link['params'] ?? null, 'dedup_key' => $dedupKey, 'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // pesan yang sama sudah ada (balapan)
        }

        foreach ($channels as $channel) {
            if (! $this->channelEnabled($channel, $user)) {
                continue;
            }

            $delivery = NotificationDelivery::create(['message_id' => $message->id, 'channel' => $channel, 'status' => 'queued']);
            DeliverNotification::dispatch($delivery->id);
        }
    }

    private function channelEnabled(string $channel, User $user): bool
    {
        if ($channel === 'email' && ! $this->parameters->get('ntf.email_enabled')) { // TODO-DEC-08
            return false;
        }

        return NotificationPreference::query()->where('user_id', $user->id)->where('channel', $channel)->value('enabled') !== false;
    }
}
