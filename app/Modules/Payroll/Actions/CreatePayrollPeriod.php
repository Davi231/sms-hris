<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayRules;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/** PAY-002: periode reguler satu per bulan, atau periode koreksi yang menunjuk periode asal yang sudah final (PAY-004). */
class CreatePayrollPeriod
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{month?: mixed, start?: mixed, end?: mixed, source_id?: mixed} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?PayrollPeriod
    {
        $source = (int) ($data['source_id'] ?? 0) ?: null;
        Gate::forUser($actor)->authorize($source ? 'PAY.adjust' : 'PAY.calculate', new SimulatedResource([]));

        $result = null;

        // Satu pembuatan pada satu waktu, agar pemeriksaan tanggal bertumpang tindih tidak balapan.
        $lock = Cache::lock('pay.period.create', 10);
        $lock->block(5);

        try {
            $this->once('pay.period.'.$idempotencyKey, function () use ($actor, $data, $source, &$result) {
                if ($source !== null) {
                    $origin = PayrollPeriod::query()->lockForUpdate()->findOrFail($source);

                    if ($origin->type !== 'regular' || ! in_array($origin->getAttribute('status'), PayrollPeriod::FINAL, true)) {
                        PayRules::fail('source_id', 'source');
                    }

                    $number = PayrollPeriod::query()->where('source_id', $origin->id)->count() + 1;
                    $values = ['code' => $origin->code.'-ADJ'.$number, 'type' => 'adjustment', 'source_id' => $origin->id, 'period_start' => $origin->period_start, 'period_end' => $origin->period_end];
                } else {
                    $month = (string) ($data['month'] ?? '');

                    if (! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month)) {
                        PayRules::fail('month', 'month');
                    }

                    // Cut-off bawaan = bulan kalender; dapat diubah per periode. TODO-DEC-04
                    $first = Carbon::createFromFormat('!Y-m', $month);
                    $start = ($data['start'] ?? '') ? ShiftRules::date($data['start'], 'start') : $first->toDateString();
                    $end = ($data['end'] ?? '') ? ShiftRules::date($data['end'], 'end') : $first->copy()->endOfMonth()->toDateString();

                    if ($end < $start) {
                        PayRules::fail('end', 'dates');
                    }

                    // Dua periode reguler bertanggal sama akan menghitung lembur dan cuti dua kali.
                    $other = PayrollPeriod::query()->where('type', 'regular')->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->value('code');

                    if ($other !== null) {
                        PayRules::fail('month', 'overlap', ['code' => $other]);
                    }

                    $values = ['code' => $month, 'type' => 'regular', 'period_start' => $start, 'period_end' => $end, 'regular_key' => $month];
                }

                try {
                    $period = PayrollPeriod::create($values + ['status' => 'open', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
                } catch (UniqueConstraintViolationException) {
                    PayRules::fail('month', 'exists');
                }

                $this->audit->record('payroll.period.created', actor: $actor, object: $period, critical: true, metadata: ['code' => $period->code, 'type' => $period->type]);
                $result = $period;
            });
        } finally {
            $lock->release();
        }

        return $result;
    }
}
