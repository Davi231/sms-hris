<?php

namespace App\Modules\Recruitment\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Modules\Recruitment\Models\Stage;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/** Workflow awal (1 tahap, dengan pemisahan tugas) dan data awal modul. Nilai sementara; aman dijalankan berulang. */
class RecruitmentSeeder extends Seeder
{
    public function run(): void
    {
        $this->workflow('ats.vacancy', 'Pengesahan lowongan', 'ATS.approve');
        $this->workflow('ats.offer', 'Persetujuan penawaran', 'ATS.approve');

        // TODO-DEC-05: tahap bawaan sementara; ubah lewat halaman Tahap Seleksi.
        if (! Stage::query()->whereNull('service_type_id')->exists()) {
            foreach (['Penyaringan', 'Shortlist', 'Wawancara', 'Asesmen', 'Penawaran'] as $i => $name) {
                Stage::create(['service_type_id' => null, 'name' => $name, 'position' => $i + 1]);
            }
        }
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
