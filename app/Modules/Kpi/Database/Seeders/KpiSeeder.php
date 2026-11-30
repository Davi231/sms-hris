<?php

namespace App\Modules\Kpi\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-03: workflow awal reviu hasil KPI, 1 tahap (KPI.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class KpiSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'kpi.result', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Review hasil KPI', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Review atasan', 'permission' => 'KPI.review', 'fallback_permission' => 'APR.fallback']);
    }
}
