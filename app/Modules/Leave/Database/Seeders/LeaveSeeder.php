<?php

namespace App\Modules\Leave\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/**
 * Hanya workflow persetujuan (tidak ada jenis atau kuota cuti bawaan). Keputusan pemilik proyek 2026-11-28: 1 tahap (LEV.review) dengan
 * pemisahan tugas; dapat diubah lewat APR. TODO-DEC-02. Aman dijalankan berulang.
 */
class LeaveSeeder extends Seeder
{
    public function run(): void
    {
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['transaction_type' => 'lev.request', 'scope_key' => 'company', 'version' => 1],
            ['name' => 'Persetujuan cuti', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
        );

        ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan atasan', 'permission' => 'LEV.review', 'fallback_permission' => 'APR.fallback']);
    }
}
