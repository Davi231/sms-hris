<?php

namespace App\Modules\Notification\Actions;

use App\Models\User;
use App\Modules\Notification\Jobs\DeliverNotification;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** NTF-004: mengulang delivery gagal/dead letter tanpa menggandakan pesan (satu delivery per message+kanal). Perlu NTF.retry. */
class RetryDelivery
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, NotificationDelivery $delivery, string $key): ?NotificationDelivery
    {
        Gate::forUser($actor)->authorize('NTF.retry');

        $result = null;

        $this->once($key, function () use ($actor, $delivery, &$result) {
            $locked = NotificationDelivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if (! in_array($locked->status, ['dead_letter', 'failed', 'retry'], true)) {
                throw ValidationException::withMessages(['delivery' => __('ntf::ntf.errors.not_retryable')]);
            }

            $locked->update(['status' => 'queued', 'attempts' => 0, 'next_attempt_at' => null]);
            $this->audit->record('notification.delivery.retried', actor: $actor, object: $locked, metadata: ['channel' => $locked->channel]);

            $result = $locked;
        });

        if ($result !== null) {
            DeliverNotification::dispatch($result->id);
        }

        return $result?->fresh();
    }
}
