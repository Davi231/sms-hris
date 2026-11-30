<?php

namespace App\Modules\Attendance\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-02: workflow awal koreksi absensi, 1 tahap (ATT.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'att.correction', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan koreksi absensi', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan atasan', 'permission' => 'ATT.review', 'fallback_permission' => 'APR.fallback']);
    }
}
