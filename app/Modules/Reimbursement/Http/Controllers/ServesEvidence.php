<?php

namespace App\Modules\Reimbursement\Http\Controllers;

use App\Models\User;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Storage;

/** Unduhan bukti klaim: pemanggil sudah memeriksa izin; unduhan diaudit. */
trait ServesEvidence
{
    private function serve(User $user, ReimbursementClaim $claim, AuditLogger $audit)
    {
        abort_unless(Storage::disk('reimbursement')->exists($claim->evidence_path), 404);
        $audit->record('reimbursement.evidence.downloaded', actor: $user, object: $claim, critical: true);

        return Storage::disk('reimbursement')->download($claim->evidence_path, $claim->evidence_name, ['Content-Type' => $claim->evidence_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
