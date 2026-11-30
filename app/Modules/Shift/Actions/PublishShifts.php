<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPublication;
use App\Modules\Shift\PublishPlanner;
use App\Modules\Shift\ShiftPublisher;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SHF-004: menerbitkan draf dalam rentang tanggal dan scope SHF.publish. Baris bermasalah tetap draf; tanggal yang sudah lewat tidak diterbitkan
 * di sini (lihat SubmitShiftCorrection). Draf yang berubah sejak preview menolak publikasi (UJ-02).
 */
class PublishShifts
{
    use Idempotent;

    public function __construct(private readonly PublishPlanner $planner, private readonly ShiftPublisher $publisher) {}

    /** @param array{from?: string, to?: string, site_id?: ?int, employee_id?: ?int} $filter */
    public function handle(User $actor, array $filter, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftPublication
    {
        Gate::forUser($actor)->authorize('SHF.publish');

        $result = null;

        $this->once('shf.publish.'.$idempotencyKey, function () use ($actor, $filter, $expectedVersion, &$result) {
            $employees = $this->planner->drafts($actor, $filter, ['SHF.publish'])->pluck('employee_id')->unique()->sort()->values();
            Employee::query()->whereIn('id', $employees)->orderBy('id')->lockForUpdate()->get();

            $drafts = $this->planner->drafts($actor, $filter, ['SHF.publish'], lock: true);
            RecordVersion::assert($expectedVersion, $drafts);

            [$past, $current] = $drafts->partition(fn (ShiftEntry $e) => $this->planner->isPast($e));
            ['ready' => $ready, 'blocked' => $blocked] = $this->publisher->split($current);

            if ($ready->isEmpty()) {
                $message = $blocked !== [] ? 'publish_all_blocked' : ($past->isNotEmpty() ? 'publish_only_past' : 'publish_nothing');

                throw ValidationException::withMessages(['publish' => __('shf::shf.errors.'.$message)]);
            }

            $result = $this->publisher->publish($ready, $actor->getKey())->setAttribute('blocked_count', count($blocked))->setAttribute('past_count', $past->count());
        });

        return $result;
    }
}
