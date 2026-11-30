<?php

namespace App\Modules\Shift\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** TODO-DEC-02: workflow awal koreksi jadwal tanggal lewat, 1 tahap (SHF.review) dengan pemisahan tugas. Dapat diubah lewat APR. Aman dijalankan berulang. */
class ShiftSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'shf.correction', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan koreksi jadwal', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan Operations', 'permission' => 'SHF.review', 'fallback_permission' => 'APR.fallback']);
    }
}
