<?php

namespace App\Modules\Performance\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-08: persetujuan penilaian kinerja 1 tahap (PER.approve) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class PerformanceSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'per.review', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan penilaian kinerja', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan HR', 'permission' => 'PER.approve', 'fallback_permission' => 'APR.fallback']);
    }
}
