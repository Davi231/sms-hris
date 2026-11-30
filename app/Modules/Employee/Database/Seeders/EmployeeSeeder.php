<?php

namespace App\Modules\Employee\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-01: workflow persetujuan awal 1 tahap (EMP.approve, HR Manager) untuk perubahan identitas dan rekening. Aman dijalankan berulang. */
class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['emp.identity', 'emp.bank'] as $type) {
            $workflow = ApprovalWorkflow::firstOrCreate(
                ['transaction_type' => $type, 'scope_key' => 'company', 'version' => 1],
                ['name' => 'Persetujuan perubahan data employee', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
            );

            ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan HR Manager', 'permission' => 'EMP.approve', 'fallback_permission' => 'APR.fallback']);
        }
    }
}
