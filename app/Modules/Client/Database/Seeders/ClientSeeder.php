<?php

namespace App\Modules\Client\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-01: workflow override penutupan klien, 1 tahap (CLI.review). Aman dijalankan berulang. */
class ClientSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'cli.closure', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan penutupan klien (override)', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan Operations Manager', 'permission' => 'CLI.review', 'fallback_permission' => 'APR.fallback']);
    }
}
