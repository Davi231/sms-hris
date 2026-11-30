<?php

namespace App\Modules\Contract\Actions;

use App\Models\User;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\MergeData;
use App\Modules\Contract\Models\Contract;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** CTR-003: ajukan kontrak; variabel kosong memblokir (EX-CTR). Data digabung ulang dari data terbaru. */
class SubmitContract
{
    use Idempotent;

    public function __construct(private readonly ContractAccess $access, private readonly MergeData $merge, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Contract $contract, string $idempotencyKey): ?Contract
    {
        Gate::forUser($actor)->authorize('CTR.submit', $contract);

        $result = null;

        $this->once('ctr.submit.'.$idempotencyKey, function () use ($actor, $contract, $idempotencyKey, &$result) {
            $locked = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if (! in_array($locked->getAttribute('status'), ['generated', 'returned'], true)) {
                ContractAccess::fail('contract', 'status');
            }

            $values = $this->merge->values($locked->employee, $locked->start_date->toDateString(), $locked->end_date?->toDateString(), $locked->salary_amount === null ? null : (float) $locked->salary_amount);
            $body = $locked->templateVersion->body;
            $missing = MergeData::missing($body, $values);

            if ($missing !== []) {
                ContractAccess::fail('contract', 'missing_list', ['names' => implode(', ', $missing)]);
            }

            $locked->update(['data' => $values, 'body' => MergeData::render($body, $values), 'last_edited_by' => $actor->getKey()]);
            $this->engine->submit($locked, 'ctr.contract', $actor, $locked->label().' · '.$locked->employee->employee_number, 'ctr.engine.'.$idempotencyKey); // tanpa gaji
            $this->audit->record('contract.document.submitted', actor: $actor, object: $locked, critical: true);
            $result = $locked->fresh();
        });

        return $result;
    }
}
