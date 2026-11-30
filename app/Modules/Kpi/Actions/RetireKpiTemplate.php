<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Template dipensiunkan: tidak dapat dipakai penilaian baru; yang sudah berjalan tetap pada versinya. */
class RetireKpiTemplate
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiTemplate $template, ?string $reason, string $idempotencyKey): ?KpiTemplate
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.retire.'.$idempotencyKey, function () use ($actor, $template, $reason, &$result) {
            $locked = $this->lockTemplate($template->id);

            if ($locked->status === 'retired') {
                KpiRules::fail('template', 'retired');
            }

            $reason = KpiRules::text($reason, 'reason');
            $locked->update(['status' => 'retired', 'retired_reason' => $reason, 'retired_by' => $actor->getKey(), 'retired_at' => now()]);
            $this->audit->record('kpi.template.retired', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
