<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concerns\LockRows;
use App\Support\Export\Csv;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * OVT-004: memasukkan lembur TERVERIFIKASI dalam periode cut-off (dipilih saat ekspor; periode payroll resmi menyusul di PAY) ke satu batch.
 * Sekali per lembur: ekspor ulang tidak menggandakan komponen, dan mengunduh batch lagi menghasilkan isi yang sama. Hanya durasi (DEC-04).
 */
class ExportOvertime
{
    use Idempotent;

    public const COLUMNS = ['batch_id', 'number', 'employee_number', 'name', 'work_date', 'planned_minutes', 'counted_minutes', 'verified_minutes', 'source'];

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly AuditLogger $audit) {}

    /** @param array{from?: string, to?: string} $filter */
    public function handle(User $actor, array $filter, string $idempotencyKey): ?OvertimeExport
    {
        Gate::forUser($actor)->authorize('OVT.export');

        $result = null;

        $this->once('ovt.export.'.$idempotencyKey, function () use ($actor, $filter, &$result) {
            [$from, $to] = [ShiftRules::date($filter['from'] ?? null, 'from'), ShiftRules::date($filter['to'] ?? null, 'to')];

            if ($to < $from) {
                throw ValidationException::withMessages(['to' => __('ovt::ovt.errors.period')]);
            }

            // Diperiksa ulang sesudah dikunci: pembatalan atau ekspor lain dapat mendahului.
            $rows = LockRows::byKey($this->pending($actor, $from, $to))->filter(fn (OvertimeRequest $r) => $r->getAttribute('status') === 'verified' && $r->export_id === null)->values();

            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['from' => __('ovt::ovt.errors.nothing_to_export')]);
            }

            $batch = OvertimeExport::create(['from_date' => $from, 'to_date' => $to, 'item_count' => $rows->count(), 'total_minutes' => (int) $rows->sum('verified_minutes'), 'actor_id' => $actor->getKey()]);
            $rows->each(fn (OvertimeRequest $r) => $r->fill(['status' => 'exported', 'export_id' => $batch->id])->save());
            $this->audit->record('overtime.exported', actor: $actor, object: $batch, critical: true,
                metadata: ['from' => $from, 'to' => $to, 'items' => $rows->pluck('id')->all(), 'minutes' => $batch->total_minutes]);

            $result = $batch->fresh();
        });

        return $result;
    }

    /** Lembur terverifikasi yang belum diekspor, dalam scope izin ekspor. */
    public function pending(User $actor, string $from, string $to)
    {
        return $this->scope->requests(OvertimeRequest::query(), $actor, ['OVT.export'])->where('status', 'verified')->whereNull('export_id')
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->orderBy('work_date')->orderBy('id');
    }

    /** PRD H.3: yang belum selesai pada periode itu ditampilkan untuk ditinjau, bukan dianggap nol. */
    public function unfinished(User $actor, string $from, string $to)
    {
        return $this->scope->requests(OvertimeRequest::query(), $actor, ['OVT.export'])->whereIn('status', ['in_review', 'returned', 'approved', 'realized'])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->orderBy('work_date')->orderBy('id');
    }

    /** Terverifikasi sebelum periode dan belum pernah diekspor, agar tidak terlewat. @return array{count: int, minutes: int} */
    public function olderPending(User $actor, string $from): array
    {
        $query = $this->scope->requests(OvertimeRequest::query(), $actor, ['OVT.export'])->where('status', 'verified')->whereNull('export_id')->whereDate('work_date', '<', $from);

        return ['count' => (clone $query)->count(), 'minutes' => (int) (clone $query)->sum('verified_minutes')];
    }

    /** @return list<list<mixed>> baris pertama = nama kolom */
    public function lines(OvertimeExport $batch): array
    {
        $lines = $batch->items()->with('employee')->get()->map(fn (OvertimeRequest $r) => array_map([Csv::class, 'cell'], [
            $batch->id, $r->number(), $r->employee->employee_number, $r->employee->full_name, $r->work_date->toDateString(), $r->planned_minutes, $r->counted_minutes, $r->verified_minutes, $r->actual_source,
        ]))->all();

        return [self::COLUMNS, ...$lines];
    }
}
