<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Config\Parameters;
use App\Modules\Notification\Channels\ChannelRegistry;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Support\Audit\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mengirim satu delivery lewat kanalnya. Retry dikelola di sini (batas dari parameter), bukan oleh antrean:
 * delivered/dead_letter tidak dikirim ulang, jadi menjalankan job dua kali tidak menggandakan pesan.
 */
class DeliverNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(ChannelRegistry $channels, Parameters $parameters, AuditLogger $audit): void
    {
        $delivery = DB::transaction(function () {
            $delivery = NotificationDelivery::query()->lockForUpdate()->find($this->deliveryId);

            return $delivery && in_array($delivery->status, ['queued', 'retry'], true) ? $delivery : null;
        });

        if ($delivery === null) {
            return;
        }

        $message = $delivery->message;
        $channel = $channels->get($delivery->channel);

        try {
            $channel ?? throw new \RuntimeException("Kanal tidak tersedia: {$delivery->channel}");
            $channel->send($message, $message->recipient);

            $delivery->update(['status' => 'delivered', 'attempts' => $delivery->attempts + 1, 'sent_at' => now(), 'last_error' => null, 'next_attempt_at' => null]);
        } catch (Throwable $e) {
            $attempts = $delivery->attempts + 1;
            $max = (int) $parameters->get('ntf.retry.max_attempts'); // TODO-DEC-08

            if ($attempts >= $max) {
                $delivery->update(['status' => 'dead_letter', 'attempts' => $attempts, 'last_error' => self::safeError($e), 'next_attempt_at' => null]);
                $audit->record('notification.delivery.dead_letter', object: $delivery, metadata: ['channel' => $delivery->channel, 'attempts' => $attempts]);

                return;
            }

            $backoff = (array) $parameters->get('ntf.retry.backoff_minutes'); // TODO-DEC-08
            $delay = (int) ($backoff[$attempts - 1] ?? end($backoff) ?: 1);

            $delivery->update(['status' => 'retry', 'attempts' => $attempts, 'last_error' => self::safeError($e), 'next_attempt_at' => now()->addMinutes($delay)]);
            self::dispatch($delivery->id)->delay(now()->addMinutes($delay));
        }
    }

    /** Pesan galat disamarkan (rahasia) dan dipotong sebelum disimpan. */
    public static function safeError(Throwable $e): string
    {
        $text = preg_replace('/(password|passwd|token|secret|key|authorization)\s*[=:]\s*\S+/i', '$1=[redacted]', $e->getMessage());

        return mb_substr($text, 0, 500);
    }
}
