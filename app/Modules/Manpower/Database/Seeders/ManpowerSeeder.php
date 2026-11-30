<?php

namespace App\Modules\Manpower\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-01: workflow awal permintaan tenaga, 1 tahap (MAN.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class ManpowerSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'man.request', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan permintaan tenaga', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan Operations Manager', 'permission' => 'MAN.review', 'fallback_permission' => 'APR.fallback']);
    }
}
