<?php

namespace App\Modules\Training\Http\Controllers;

use App\Models\User;
use App\Modules\Training\Models\Certificate;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Storage;

/** Unduhan sertifikat: pemanggil sudah memeriksa izin; unduhan diaudit. */
trait ServesCertificates
{
    private function serve(User $user, Certificate $certificate, AuditLogger $audit)
    {
        abort_unless(Storage::disk('training')->exists($certificate->file_path), 404);
        $audit->record('training.certificate.downloaded', actor: $user, object: $certificate, critical: true);

        return Storage::disk('training')->download($certificate->file_path, $certificate->file_name, ['Content-Type' => $certificate->file_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
