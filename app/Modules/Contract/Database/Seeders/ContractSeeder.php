<?php

namespace App\Modules\Contract\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** Workflow awal (1 tahap, dengan pemisahan tugas) dan data awal modul. Nilai sementara; aman dijalankan berulang. */
class ContractSeeder extends Seeder
{
    public function run(): void
    {
        $this->workflow('ctr.template', 'Pengesahan template kontrak', 'CTR.approve');
        $this->workflow('ctr.contract', 'Persetujuan kontrak', 'CTR.approve');
    }

    private function workflow(string $type, string $label, string $permission): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => $type, 'scope_key' => 'company', 'version' => 1],
            ['name' => $label, 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => $label, 'permission' => $permission, 'fallback_permission' => 'APR.fallback']);
    }
}
