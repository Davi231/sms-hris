<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Models\AuditDomain;
use App\Support\Audit\AuditEvents;

class AuditDomains
{
    public function sync(): void
    {
        foreach (AuditEvents::domains() as $key) {
            AuditDomain::firstOrCreate(['key' => $key]);
        }
    }
}
