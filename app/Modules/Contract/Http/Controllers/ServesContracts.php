<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Modules\Contract\Models\Contract;
use App\Support\Audit\AuditLogger;
use App\Support\Documents\SimpleDocx;
use App\Support\Documents\SimplePdf;
use Illuminate\Http\Request;

/** CTR-004: unduhan dari isi yang sudah dibekukan; hanya setelah disetujui. Setiap unduhan diaudit. */
trait ServesContracts
{
    private function document(Request $request, Contract $contract, string $format, AuditLogger $audit)
    {
        abort_if($contract->locked_at === null || $contract->getAttribute('status') === 'cancelled', 404);
        $audit->record('contract.document.downloaded', actor: $request->user(), object: $contract, critical: true, metadata: ['format' => $format]);
        $content = $format === 'pdf' ? SimplePdf::make($contract->body) : SimpleDocx::make($contract->body);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $contract->label()).'.'.$format;

        return response($content, 200, ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
