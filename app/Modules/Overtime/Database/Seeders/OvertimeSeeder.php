<?php

namespace App\Modules\Overtime\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-02: workflow awal persetujuan rencana lembur, 1 tahap (OVT.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class OvertimeSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'ovt.request', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan lembur', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan atasan', 'permission' => 'OVT.review', 'fallback_permission' => 'APR.fallback']);
    }
}
