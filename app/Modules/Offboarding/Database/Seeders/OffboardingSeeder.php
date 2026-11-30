<?php

namespace App\Modules\Offboarding\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** Workflow awal (1 tahap, dengan pemisahan tugas) dan data awal modul. Nilai sementara; aman dijalankan berulang. */
class OffboardingSeeder extends Seeder
{
    public function run(): void
    {
        $this->workflow('off.request', 'Persetujuan offboarding', 'OFF.approve');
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
