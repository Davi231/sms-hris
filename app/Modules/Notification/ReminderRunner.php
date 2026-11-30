<?php

namespace App\Modules\Notification;

use App\Modules\Notification\Models\ReminderLog;
use App\Modules\Notification\Models\ReminderRule;
use Illuminate\Support\Facades\DB;

/**
 * Mengirim pengingat menurut aturan (NTF-003). Pencatatan reminder_log dilakukan lebih dulu dan dalam transaksi,
 * sehingga event yang sama tidak pernah mengirim pengingat ganda; tanpa repeat_minutes hanya sekali.
 */
class ReminderRunner
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @param iterable<ReminderSource> $sources */
    public function run(iterable $sources): int
    {
        $sent = 0;

        foreach ($sources as $source) {
            foreach (ReminderRule::query()->where('enabled', true)->where('source', $source->key())->get() as $rule) {
                foreach ($source->candidates() as $candidate) {
                    $sent += $this->handle($rule, $candidate) ? 1 : 0;
                }
            }
        }

        return $sent;
    }

    /** @param array<string, mixed> $c */
    private function handle(ReminderRule $rule, array $c): bool
    {
        $recipient = $c['recipient'];

        if (! $recipient->isActive()) {
            return false;
        }

        $number = DB::transaction(function () use ($rule, $c, $recipient) {
            $log = ReminderLog::query()->lockForUpdate()->firstOrNew([
                'rule_id' => $rule->id, 'subject_type' => $c['subject_type'], 'subject_id' => $c['subject_id'], 'recipient_id' => $recipient->id,
            ]);

            if (! $this->due($rule, $log, $c['since'])) {
                return null;
            }

            $log->sent_count = ($log->sent_count ?? 0) + 1;
            $log->last_sent_at = now();
            $log->save();

            return $log->sent_count;
        });

        if ($number === null) {
            return false;
        }

        $this->notifier->notify($rule->event_key, [$recipient], $c['params'], $c['link'] ?? null, "reminder:{$rule->id}:{$c['subject_type']}:{$c['subject_id']}:{$number}");

        return true;
    }

    private function due(ReminderRule $rule, ReminderLog $log, $since): bool
    {
        if (! $log->exists) {
            return now()->gte($since->copy()->addMinutes($rule->after_minutes));
        }

        if ($rule->repeat_minutes === null || $log->sent_count >= 1 + $rule->max_repeats) {
            return false;
        }

        return now()->gte($log->last_sent_at->copy()->addMinutes($rule->repeat_minutes));
    }
}
