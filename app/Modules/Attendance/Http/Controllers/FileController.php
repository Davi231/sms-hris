<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Shift\ShiftAccess;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Selfie dan bukti koreksi (aturan 10): disk privat, tautan bertanda tangan berumur pendek, izin dan scope tetap diperiksa, dan setiap akses
 * dicatat kritis sebelum berkas keluar.
 */
class FileController extends Controller
{
    public const MINUTES = 5;

    public function __construct(private readonly AuditLogger $audit, private readonly ShiftAccess $access) {}

    public function photo(Request $request, AttendanceEvent $event): StreamedResponse
    {
        Gate::forUser($request->user())->authorize('ATT.view', $event->record);
        abort_if($event->photo_path === null || ! Storage::disk('attendance')->exists($event->photo_path), 404);
        $this->audit->record('attendance.photo.viewed', actor: $request->user(), object: $event->record, critical: true, metadata: ['event' => $event->id]);

        return $this->send($event->photo_path, 'image/jpeg', 'selfie-'.$event->id.'.jpg');
    }

    public function evidence(Request $request, AttendanceCorrection $correction): StreamedResponse
    {
        $this->access->authorizeAny($request->user(), ['ATT.view', 'ATT.review'], $correction);
        abort_if($correction->evidence_path === null || ! Storage::disk('attendance')->exists($correction->evidence_path), 404);
        $this->audit->record('attendance.evidence.viewed', actor: $request->user(), object: $correction, critical: true);

        return $this->send($correction->evidence_path, $correction->evidence_mime, $correction->number().'.'.pathinfo($correction->evidence_path, PATHINFO_EXTENSION));
    }

    private function send(string $path, string $mime, string $name): StreamedResponse
    {
        return Storage::disk('attendance')->response($path, $name, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
            $mime === 'application/pdf' ? 'attachment' : 'inline');
    }
}
