<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** PAY-004: komponen koreksi atau variabel pada periode yang belum disetujui, beralasan. Perhitungan harus diulang. */
class SavePayAdjustment
{
    use Idempotent;

    public function __construct(private readonly PayRules $rules, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  remove = id yang dicabut */
    public function handle(User $actor, PayrollPeriod $period, array $data, string $idempotencyKey): ?PayAdjustment
    {
        Gate::forUser($actor)->authorize('PAY.adjust', $period);

        if (! $this->rules->field($actor, 'PAY.adjust', $period, 'employee.salary', 'edit')) {
            abort(403);
        }

        $result = null;

        $this->once('pay.adjust.'.$idempotencyKey, function () use ($actor, $period, $data, &$result) {
            $locked = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);

            if (! in_array($locked->getAttribute('status'), ['open', 'cutoff', 'calculated', 'reviewed'], true)) {
                PayRules::fail('period', 'locked');
            }

            if (($data['remove'] ?? null) !== null) {
                $row = PayAdjustment::query()->where('period_id', $locked->id)->whereNull('removed_at')->findOrFail((int) $data['remove']);
                $row->update(['removed_at' => now(), 'removed_by' => $actor->getKey()]);
            } else {
                $employee = Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first() ?? PayRules::fail('employee_number', 'employee');
                $code = strtoupper(trim((string) ($data['code'] ?? '')));
                $name = trim((string) ($data['name'] ?? ''));
                $reason = trim((string) ($data['reason'] ?? ''));

                if (! preg_match('/^[A-Z0-9_-]{1,30}$/', $code) || $name === '' || $reason === '' || ! in_array($data['kind'] ?? null, ['earning', 'deduction'], true)) {
                    PayRules::fail('code', 'adjustment');
                }

                $row = PayAdjustment::create(['period_id' => $locked->id, 'employee_id' => $employee->id, 'code' => $code, 'name' => mb_substr($name, 0, 120), 'kind' => $data['kind'],
                    'amount' => (string) PayRules::amount($data['amount'] ?? null, 'amount'), 'taxable' => $data['kind'] === 'earning' && ! empty($data['taxable']), 'reason' => mb_substr($reason, 0, 500), 'created_by' => $actor->getKey()]);
            }

            // Hasil lama usang: kembali ke tahap hitung.
            if (in_array($locked->getAttribute('status'), ['calculated', 'reviewed'], true)) {
                $locked->update(['status' => 'cutoff', 'reviewed_by' => null, 'last_edited_by' => $actor->getKey()]);
            }

            $this->audit->record('payroll.adjustment.'.(($data['remove'] ?? null) !== null ? 'removed' : 'added'), actor: $actor, object: $row, critical: true, metadata: ['period' => $locked->id, 'code' => $row->code, 'reason' => $row->reason]);
            $result = $row;
        });

        return $result;
    }
}
