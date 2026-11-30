<?php

namespace App\Modules\Audit\Database\Seeders;

use App\Modules\Audit\AuditDomains;
use Illuminate\Database\Seeder;

class AuditSeeder extends Seeder
{
    public function run(): void
    {
        app(AuditDomains::class)->sync();
    }
}
