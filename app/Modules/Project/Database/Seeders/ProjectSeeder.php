<?php

namespace App\Modules\Project\Database\Seeders;

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Modules\Project\Models\ServiceType;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Seeder;

/**
 * TODO-DEC-01: 19 jenis layanan dalam 4 kelompok (PRD, profil perusahaan; daftar resmi menunggu client) dan workflow persetujuan awal 1 tahap (PRO.review)
 * untuk aktivasi proyek dan kuota. Aman dijalankan berulang.
 */
class ProjectSeeder extends Seeder
{
    public const SERVICES = [
        'facility' => ['Cleaning Service', 'Housekeeping', 'Gardening', 'Pest Control', 'High Risk Cleaning', 'Handy Man'],
        'security' => ['Service Guard', 'VIP Bodyguard'],
        'support' => ['Office Boy/Girl', 'Admin', 'Driver', 'Receptionist', 'Warehouse', 'Production'],
        'agency' => ['Sales Motorist', 'Event Organizer', 'Sales Promotion', 'Beauty Advisor', 'Merchandiser'],
    ];

    public function run(): void
    {
        foreach (self::SERVICES as $group => $names) {
            foreach ($names as $name) {
                ServiceType::firstOrCreate(['code' => strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name))], ['name' => $name, 'service_group' => $group, 'is_active' => true]);
            }
        }

        foreach (['pro.project' => 'Persetujuan aktivasi proyek', 'pro.quota' => 'Persetujuan kuota proyek'] as $type => $name) {
            $workflow = ApprovalWorkflow::firstOrCreate(
                ['transaction_type' => $type, 'scope_key' => 'company', 'version' => 1],
                ['name' => $name, 'scope_type' => 'company', 'status' => 'active', 'effective_from' => BusinessDate::today(), 'separation_of_duties' => true],
            );

            ApprovalWorkflowStep::firstOrCreate(['workflow_id' => $workflow->id, 'position' => 1, 'slot' => 1], ['name' => 'Persetujuan Operations Manager', 'permission' => 'PRO.review', 'fallback_permission' => 'APR.fallback']);
        }
    }
}
