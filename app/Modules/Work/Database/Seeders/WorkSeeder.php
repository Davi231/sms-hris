<?php

namespace App\Modules\Work\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-03: workflow awal review laporan, 1 tahap (WRK.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class WorkSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'wrk.report', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Review laporan kerja', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Review atasan', 'permission' => 'WRK.review', 'fallback_permission' => 'APR.fallback']);
    }
}
