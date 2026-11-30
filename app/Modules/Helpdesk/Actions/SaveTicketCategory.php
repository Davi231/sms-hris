<?php

namespace App\Modules\Helpdesk\Actions;

use App\Models\User;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Helpdesk\TicketAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Konfigurasi kategori, antrean, prioritas bawaan, dan SLA (HLP.configure). Tiket lama tidak berubah. */
class SaveTicketCategory
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?TicketCategory $category = null, ?string $version = null): ?TicketCategory
    {
        Gate::forUser($actor)->authorize('HLP.configure', new SimulatedResource([]));

        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $queue = (string) ($data['queue'] ?? '');
        $priority = (string) ($data['default_priority'] ?? 'normal');
        $status = (string) ($data['status'] ?? 'active');
        $hours = [];

        foreach (['first_response_hours', 'resolve_hours'] as $field) {
            $value = trim((string) ($data[$field] ?? ''));

            if ($value !== '' && (! ctype_digit($value) || (int) $value < 1 || (int) $value > 10000)) {
                TicketAccess::fail($field, 'hours');
            }

            $hours[$field] = $value === '' ? null : (int) $value;
        }

        if ($category === null && ! preg_match('/^[A-Z0-9_-]{2,40}$/', $code)) {
            TicketAccess::fail('code', 'code');
        }

        if ($name === '' || mb_strlen($name) > 120) {
            TicketAccess::fail('name', 'name');
        }

        if (! isset(TicketAccess::QUEUES[$queue]) || ! in_array($priority, TicketCategory::PRIORITIES, true) || ! in_array($status, ['active', 'inactive'], true)) {
            TicketAccess::fail('queue', 'queue');
        }

        $result = null;

        $this->once('hlp.category.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $category, $version, $code, $name, $queue, $priority, $status, $hours, &$result) {
            $values = ['name' => $name, 'queue' => $queue, 'default_priority' => $priority, 'status' => $status] + $hours;

            if ($category === null) {
                if (TicketCategory::query()->where('code', $code)->exists()) {
                    TicketAccess::fail('code', 'code_taken');
                }

                $result = TicketCategory::create($values + ['code' => $code]);
            } else {
                $locked = TicketCategory::query()->lockForUpdate()->findOrFail($category->id);
                RecordVersion::assert((string) $version, $locked);
                $locked->update($values);
                $result = $locked;
            }

            $this->audit->record('hlp.category.saved', actor: $actor, object: $result, critical: true, metadata: ['code' => $result->code, 'queue' => $queue, 'status' => $status] + $hours);
        });

        return $result;
    }
}
