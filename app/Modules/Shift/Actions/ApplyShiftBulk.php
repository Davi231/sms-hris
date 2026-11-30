<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\BulkPlanner;
use App\Modules\Shift\ShiftStore;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Validation\ValidationException;

/** Menyimpan rencana massal sebagai draf. Rencana dihitung ULANG di dalam transaksi; jadwal yang berubah sejak preview menolak simpanan. */
class ApplyShiftBulk
{
    use Idempotent;

    public function __construct(private readonly BulkPlanner $planner, private readonly ShiftStore $store, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $spec @return array{created: int, discarded: int, skipped: int, blocked: int}|null */
    public function handle(User $actor, array $spec, string $idempotencyKey, ?string $expectedVersion = null): ?array
    {
        $this->planner->authorize($actor);
        $result = null;

        $this->once('shf.bulk.'.$idempotencyKey, function () use ($actor, $spec, $expectedVersion, &$result) {
            Employee::query()->whereIn('id', $this->planner->plan($actor, $spec)['employees'])->orderBy('id')->lockForUpdate()->get();
            $plan = $this->planner->plan($actor, $spec);

            if ($expectedVersion !== null && ! hash_equals($plan['version'], $expectedVersion)) {
                throw ValidationException::withMessages(['version' => __('common.errors.stale')]);
            }

            $summary = ['created' => 0, 'discarded' => 0, 'skipped' => $plan['counts']['skip'], 'blocked' => $plan['counts']['blocked']];

            foreach ($plan['rows'] as $row) {
                if (in_array($row['action'], ['create', 'replace'], true)) {
                    $this->store->draft($actor, $row['candidate'], $this->store->slot($row['employee_id'], $row['date']));
                    $summary['created']++;
                } elseif ($row['action'] === 'discard') {
                    $this->store->discard($actor, $row['current']);
                    $summary['discarded']++;
                }
            }

            if ($summary['created'] + $summary['discarded'] === 0) {
                throw ValidationException::withMessages(['bulk' => __('shf::shf.errors.bulk_nothing')]);
            }

            $this->audit->record('shift.bulk.applied', actor: $actor, metadata: $summary + ['spec' => array_filter($spec)]);
            $result = $summary;
        });

        return $result;
    }
}
