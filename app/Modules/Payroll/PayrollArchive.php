<?php

namespace App\Modules\Payroll;

use App\Modules\Payroll\Models\PayInput;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayRevision;
use App\Modules\Payroll\Models\PayrollPeriod;

/** Simpan keadaan periode sebelum hasil ditimpa, persetujuan dibatalkan, atau file bank dibatalkan. Tanpa hasil, tidak ada yang diarsipkan. */
class PayrollArchive
{
    public function keep(PayrollPeriod $period, string $event, int $actorId): void
    {
        $results = PayResult::query()->where('period_id', $period->id)->orderBy('employee_id')->get();

        if ($results->isEmpty()) {
            return;
        }

        PayRevision::create(['period_id' => $period->id, 'revision' => $period->revision, 'event' => $event, 'actor_id' => $actorId, 'data' => [
            'period' => ['status' => $period->getAttribute('status'), 'calculated_by' => $period->calculated_by, 'approved_by' => $period->approved_by, 'approved_at' => $period->approved_at?->toIso8601String()],
            'inputs' => PayInput::query()->where('period_id', $period->id)->orderBy('employee_id')->get()->map(fn (PayInput $i) => ['employee_id' => $i->employee_id, 'data' => $i->data])->all(),
            'results' => $results->map(fn (PayResult $r) => $r->only(['employee_id', 'status', 'gross', 'deductions', 'net', 'employer', 'lines', 'issues']))->all(),
            'payments' => Payment::query()->where('period_id', $period->id)->orderBy('employee_id')->get()
                ->map(fn (Payment $p) => $p->only(['employee_id', 'reference', 'amount', 'status', 'bank_reference']) + ['exported_at' => $p->exported_at?->toIso8601String(), 'exported_by' => $p->exported_by])->all(),
        ]]);
    }
}
