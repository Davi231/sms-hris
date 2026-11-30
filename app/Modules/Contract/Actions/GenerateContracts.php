<?php

namespace App\Modules\Contract\Actions;

use App\Models\User;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\MergeData;
use App\Modules\Contract\Models\Contract;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** CTR-002: isi template yang disahkan dengan data tiap karyawan (bisa banyak sekaligus). Variabel kosong ditandai dan memblokir pengajuan. */
class GenerateContracts
{
    use Idempotent;

    public function __construct(private readonly ContractAccess $access, private readonly MergeData $merge, private readonly AuditLogger $audit) {}

    /** @param array{template_id?: mixed, employee_ids?: mixed, start_date?: mixed, end_date?: mixed, salary?: mixed, parent_id?: ?int} $data @return Contract|null yang pertama */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Contract
    {
        Gate::forUser($actor)->authorize('CTR.create');

        $result = null;

        $this->once('ctr.generate.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $template = ContractTemplate::query()->lockForUpdate()->find((int) ($data['template_id'] ?? 0));
            $version = $template?->status === 'active' ? $template->approvedVersion() : null;

            if ($version === null) {
                ContractAccess::fail('template_id', 'template');
            }

            $start = ShiftRules::date($data['start_date'] ?? null, 'start_date');
            $end = ($data['end_date'] ?? '') !== '' && $data['end_date'] !== null ? ShiftRules::date($data['end_date'], 'end_date') : null;

            if ($end !== null && $end < $start) {
                ContractAccess::fail('end_date', 'dates');
            }

            $salary = trim((string) ($data['salary'] ?? ''));

            if ($salary !== '' && ! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $salary)) {
                ContractAccess::fail('salary', 'salary');
            }

            $salary = $salary === '' ? null : (float) $salary;
            $ids = collect(is_array($data['employee_ids'] ?? null) ? $data['employee_ids'] : [])->map(fn ($id) => (int) $id)->unique()->values();

            if ($ids->isEmpty() || $ids->count() > 200) {
                ContractAccess::fail('employee_ids', 'employees');
            }

            $employees = Employee::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($employees->count() !== $ids->count(), 404);

            foreach ($employees as $employee) {
                $subject = $this->access->employee($employee, $start);
                Gate::forUser($actor)->authorize('CTR.create', $subject);

                if (! $this->access->fieldsAllowed($actor, 'CTR.create', $subject, $version->body)) {
                    ContractAccess::fail('template_id', 'field');
                }

                $placement = $this->merge->placement($employee, $start);
                $values = $this->merge->values($employee, $start, $end, $salary);
                $contract = Contract::create(['employee_id' => $employee->id, 'template_id' => $template->id, 'template_version_id' => $version->id, 'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id,
                    'parent_id' => $data['parent_id'] ?? null, 'start_date' => $start, 'end_date' => $end, 'salary_amount' => $salary, 'status' => 'generated',
                    'data' => $values, 'body' => MergeData::render($version->body, $values), 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
                $this->audit->record('contract.document.generated', actor: $actor, object: $contract, critical: true, metadata: ['employee_id' => $employee->id, 'template' => $template->code, 'version' => $version->version]);
                $result ??= $contract;
            }
        });

        return $result;
    }
}
