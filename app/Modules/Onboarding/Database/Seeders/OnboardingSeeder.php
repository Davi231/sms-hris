<?php

namespace App\Modules\Onboarding\Database\Seeders;

use App\Modules\Onboarding\Models\Requirement;
use Illuminate\Database\Seeder;

/** TODO-DEC-05/06: persyaratan bawaan sementara. Aman dijalankan berulang. */
class OnboardingSeeder extends Seeder
{
    public function run(): void
    {
        if (Requirement::query()->whereNull('service_type_id')->exists()) {
            return;
        }

        $rows = [['Dokumen identitas diterima', 'manual', true], ['Data karyawan divalidasi', 'employee_validated', true], ['Kontrak ditandatangani', 'contract_signed', true],
            ['Akun karyawan terhubung', 'account_linked', true], ['Seragam dan perlengkapan', 'manual', false]];

        foreach ($rows as $i => [$label, $kind, $required]) {
            Requirement::create(['service_type_id' => null, 'label' => $label, 'kind' => $kind, 'required' => $required, 'position' => $i + 1, 'is_active' => true]);
        }
    }
}
