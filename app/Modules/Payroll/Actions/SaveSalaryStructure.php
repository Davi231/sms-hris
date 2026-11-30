<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\SalaryStructure;
use App\Modules\Payroll\PayRules;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** PAY-001: struktur gaji individu versi baru bertanggal efektif; versi lama tetap. Butuh grant ubah field gaji. */
class SaveSalaryStructure
{
    use Idempotent;

    public function __construct(private readonly PayRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{employee_number?: mixed, effective_from?: mixed, components?: mixed, reason?: mixed} $data  baris: KODE | Nama | basic|fixed|variable|deduction | jumlah | kena pajak(ya/tidak) */
    public function handle(User $actor, array $data, string $idempotencyKey): ?SalaryStructure
    {
        Gate::forUser($actor)->authorize('PAY.adjust', new SimulatedResource([]));

        if (! $this->rules->field($actor, 'PAY.adjust', new SimulatedResource([]), 'employee.salary', 'edit')) {
            abort(403);
        }

        $employee = Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first() ?? PayRules::fail('employee_number', 'employee');
        $result = null;

        $this->once('pay.salary.'.$idempotencyKey, function () use ($actor, $employee, $data, &$result) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $components = [];

            foreach (preg_split('/\r\n|\r|\n/', (string) ($data['components'] ?? '')) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                [$code, $name, $category, $amount, $taxable] = array_pad(array_map('trim', explode('|', $line)), 5, '');
                $code = strtoupper($code);

                if (! preg_match('/^[A-Z0-9_-]{1,30}$/', $code) || $name === '' || ! in_array($category, ['basic', 'fixed', 'variable', 'deduction'], true) || isset($components[$code])) {
                    PayRules::fail('components', 'components');
                }

                $components[$code] = ['code' => $code, 'name' => mb_substr($name, 0, 120), 'category' => $category, 'kind' => $category === 'deduction' ? 'deduction' : 'earning',
                    'amount' => PayRules::amount($amount, 'components'), 'taxable' => $category !== 'deduction' && ! in_array(mb_strtolower($taxable), ['tidak', 'no', '0'], true)];
            }

            if (collect($components)->where('category', 'basic')->count() !== 1 || count($components) > 40) {
                PayRules::fail('components', 'basic');
            }

            $reason = trim((string) ($data['reason'] ?? ''));

            if ($reason === '') {
                PayRules::fail('reason', 'reason');
            }

            $from = ShiftRules::date($data['effective_from'] ?? null, 'effective_from');
            $latest = SalaryStructure::query()->where('employee_id', $employee->id)->orderByDesc('version')->first();
            $row = SalaryStructure::create(['employee_id' => $employee->id, 'version' => ($latest?->version ?? 0) + 1, 'effective_from' => $from, 'components' => array_values($components), 'reason' => mb_substr($reason, 0, 500), 'created_by' => $actor->getKey()]);
            // Nominal tidak masuk audit.
            $this->audit->record('payroll.salary.saved', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['employee_id' => $employee->id, 'effective_from' => $from, 'components' => array_keys($components), 'reason' => $reason]);
            $result = $row;
        });

        return $result;
    }
}
