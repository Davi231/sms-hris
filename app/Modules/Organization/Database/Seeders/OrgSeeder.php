<?php

namespace App\Modules\Organization\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/**
 * TODO-DEC-01: struktur organisasi resmi belum diputuskan. Yang disemai hanya yang tertulis di PRD: empat kelompok layanan
 * (departemen internal sengaja tidak diisi) dan workflow persetujuan awal 1 tahap (ORG.approve) untuk tiap jenis perubahan.
 * Aman dijalankan berulang.
 */
class OrgSeeder extends Seeder
{
    public const GROUPS = ['FACILITY' => 'Facility', 'SECURITY' => 'Security', 'SUPPORT' => 'Support', 'AGENCY' => 'Agency'];

    public function run(): void
    {
        foreach (self::GROUPS as $code => $name) {
            $unit = OrgUnit::firstOrCreate(['code' => $code], ['type' => 'service_group']);
            OrgUnitVersion::firstOrCreate(['unit_id' => $unit->id, 'version' => 1], ['name' => $name, 'is_active' => true, 'effective_from' => BusinessDate::today(), 'status' => 'active']);
        }

        foreach (['org.unit', 'org.position', 'org.supervisor'] as $type) {
            $workflow = ApprovalWorkflow::firstOrCreate(
                ['transaction_type' => $type, 'scope_key' => 'company', 'version' => 1],
                ['name' => 'Persetujuan perubahan organisasi', 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
            );

            ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan HR Manager', 'permission' => 'ORG.approve', 'fallback_permission' => 'APR.fallback']);
        }
    }
}
