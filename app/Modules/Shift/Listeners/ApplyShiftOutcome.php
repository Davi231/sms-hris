<?php

namespace App\Modules\Shift\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftPublisher;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Hasil approval koreksi, di dalam transaksi keputusan. Disetujui: baris diperiksa ULANG lalu diterbitkan (gagal = keputusan dibatalkan).
 * Ditolak: perubahan dibuang. Dikembalikan atau dibatalkan: kembali menjadi draf.
 */
class ApplyShiftOutcome
{
    public function __construct(private readonly ShiftPublisher $publisher, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->correction($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $correction = $this->correction($event->request);

        if ($correction === null) {
            return;
        }

        $rows = ShiftEntry::query()->where('correction_id', $correction->id)->where('state', 'in_review')->orderBy('work_date')->orderBy('id');
        Employee::query()->whereIn('id', (clone $rows)->pluck('employee_id'))->orderBy('id')->lockForUpdate()->get();
        $rows = $rows->lockForUpdate()->get();
        $decider = $event->request->finalized_by;

        if ($event->outcome !== 'approved') {
            $state = $event->outcome === 'rejected' ? 'discarded' : 'draft';
            $rows->each(fn (ShiftEntry $e) => $e->fill(['state' => $state])->save());
            $correction->update(['status' => $event->outcome]);

            return;
        }

        ['ready' => $ready, 'blocked' => $blocked] = $this->publisher->split($rows);

        if ($blocked !== [] || $ready->isEmpty()) {
            throw ValidationException::withMessages(['correction' => $blocked === [] ? [__('shf::shf.errors.correction_nothing')] : $blocked[0]['errors']]);
        }

        $correction->update(['status' => 'approved', 'approved_by' => $decider, 'approved_at' => now()]);
        $this->publisher->publish($ready, $decider, $correction);
        $this->audit->record('shift.correction.approved', actor: $decider, object: $correction, critical: true, version: $correction->version);
    }

    private function correction(ApprovalRequest $request): ?ShiftCorrection
    {
        return $request->subject_type === ShiftCorrection::class ? ShiftCorrection::query()->lockForUpdate()->find($request->subject_id) : null;
    }
}
