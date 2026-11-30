<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\PublishPlanner;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftPublisher;
use App\Modules\Shift\ShiftRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * EX-SHF "perubahan retrospektif perlu approval": draf bertanggal lewat diajukan (satu permintaan per proyek + site) ke jenis shf.correction
 * (SHF.review, bukan pengaju). Selama menunggu, tanggal itu tidak dapat diubah.
 */
class SubmitShiftCorrection
{
    use Idempotent;

    public function __construct(
        private readonly PublishPlanner $planner, private readonly ShiftPublisher $publisher, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit,
    ) {}

    /** @param array{from?: string, to?: string, site_id?: ?int, employee_id?: ?int} $filter @return ShiftCorrection|null permintaan pertama (atribut `request_count`) */
    public function handle(User $actor, array $filter, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftCorrection
    {
        if (! collect(ShiftAccess::WRITE)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize('SHF.correct');
        }

        $result = null;

        $this->once('shf.correction.'.$idempotencyKey, function () use ($actor, $filter, $reason, $idempotencyKey, $expectedVersion, &$result) {
            $employees = $this->planner->drafts($actor, $filter, ShiftAccess::WRITE)->pluck('employee_id')->unique()->sort()->values();
            Employee::query()->whereIn('id', $employees)->orderBy('id')->lockForUpdate()->get();

            $drafts = $this->planner->drafts($actor, $filter, ShiftAccess::WRITE, lock: true);
            RecordVersion::assert($expectedVersion, $drafts);
            $reason = ShiftRules::reason($reason);
            ['ready' => $ready] = $this->publisher->split($drafts->filter(fn (ShiftEntry $e) => $this->planner->isPast($e)));

            if ($ready->isEmpty()) {
                throw ValidationException::withMessages(['correction' => __('shf::shf.errors.correction_nothing')]);
            }

            $created = $ready->groupBy(fn (ShiftEntry $e) => $e->project_id.'.'.$e->site_id)->map(function ($rows, $group) use ($actor, $reason, $idempotencyKey) {
                $correction = ShiftCorrection::create([
                    'project_id' => $rows->first()->project_id, 'site_id' => $rows->first()->site_id, 'from_date' => $rows->min('work_date'), 'to_date' => $rows->max('work_date'),
                    'reason' => $reason, 'status' => 'draft', 'version' => 1, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(),
                ]);
                $rows->each(fn (ShiftEntry $e) => $e->fill(['state' => 'in_review', 'correction_id' => $correction->id, 'last_edited_by' => $actor->getKey()])->save());

                $label = $correction->number().' · '.$correction->site->code.' · '.__('shf::shf.ui.entry_count', ['count' => $rows->count()]);
                $this->engine->submit($correction, 'shf.correction', $actor, $label, "shf.engine.{$idempotencyKey}.{$group}");
                $this->audit->record('shift.correction.submitted', actor: $actor, object: $correction, critical: true, metadata: ['entries' => $rows->pluck('id')->all(), 'reason' => $reason]);

                return $correction;
            })->values();

            $result = $created->first()->fresh()->setAttribute('request_count', $created->count());
        });

        return $result;
    }
}
