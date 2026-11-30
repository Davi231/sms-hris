<?php

namespace App\Modules\Report\Actions;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Report\Jobs\GenerateReportExport;
use App\Modules\Report\Models\ReportExport;
use App\Modules\Report\ReportAccess;
use App\Modules\Report\ReportBuilder;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** RPT-004: minta ekspor dengan filter yang sedang dilihat. Berkas disusun di antrean. */
class RequestReportExport
{
    use Idempotent;

    public function __construct(private readonly ReportAccess $access, private readonly ReportBuilder $builder, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $input */
    public function handle(User $actor, string $type, array $input, string $idempotencyKey): ?ReportExport
    {
        abort_unless(in_array($type, ReportAccess::TYPES, true), 404);
        Gate::forUser($actor)->authorize('RPT.export');
        $filters = $this->builder->filters($type, $input);

        if ($type === 'payroll') {
            $period = PayrollPeriod::query()->find($filters['period']) ?? ReportAccess::fail('period', 'period');
            abort_unless($this->access->payroll($actor, ['RPT.view', 'RPT.export'], $period), 404);
        }

        $result = null;

        $this->once('rpt.export.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $type, $filters, &$result) {
            $result = ReportExport::create(['user_id' => $actor->getKey(), 'type' => $type, 'filters' => $filters, 'scope_hash' => $this->access->fingerprint($actor), 'status' => 'queued']);
            $this->audit->record('rpt.export.requested', actor: $actor, object: $result, critical: true, metadata: ['type' => $type, 'filters' => $filters]);
            GenerateReportExport::dispatch($result->id)->afterCommit();
        });

        return $result;
    }
}
