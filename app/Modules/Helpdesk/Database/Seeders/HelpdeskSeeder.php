<?php

namespace App\Modules\Helpdesk\Database\Seeders;

use App\Modules\Helpdesk\Models\TicketCategory;
use Illuminate\Database\Seeder;

/** Kategori awal sesuai antrean PRD. SLA sengaja kosong: belum diputuskan (TODO-DEC-07). Aman dijalankan berulang. */
class HelpdeskSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['PAYROLL', 'Gaji dan slip', 'payroll'], ['TAX', 'Pajak', 'tax'], ['ATTENDANCE', 'Jadwal dan absensi', 'general'], ['EQUIPMENT', 'Seragam dan peralatan', 'equipment'],
            ['APPLICATION', 'Kendala aplikasi', 'technical'], ['CONFIDENTIAL', 'Keluhan rahasia', 'confidential'], ['OTHER', 'Lainnya', 'general'],
        ] as [$code, $name, $queue]) {
            TicketCategory::firstOrCreate(['code' => $code], ['name' => $name, 'queue' => $queue]);
        }
    }
}
