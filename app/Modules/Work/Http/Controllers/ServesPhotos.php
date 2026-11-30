<?php

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\Models\WorkReportPhoto;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Foto privat: tautan bertanda tangan berumur pendek; setiap tampilan diaudit. Pemanggil memeriksa izin lebih dulu. */
trait ServesPhotos
{
    private const LINK_MINUTES = 5;

    /** @return Collection<int, string> id foto => tautan */
    private function links(string $route, WorkReport $report, Collection $photos): Collection
    {
        return $photos->mapWithKeys(fn (WorkReportPhoto $p) => [$p->id => URL::temporarySignedRoute($route, now()->addMinutes(self::LINK_MINUTES), ['report' => $report->id, 'photo' => $p->id])]);
    }

    private function stream(Request $request, WorkReport $report, WorkReportPhoto $photo, AuditLogger $audit)
    {
        abort_if($photo->version->report_id !== $report->id || ! Storage::disk('work')->exists($photo->path), 404);
        $audit->record('work.photo.viewed', actor: $request->user(), object: $report, critical: true, metadata: ['photo' => $photo->id]);

        return Storage::disk('work')->response($photo->path, $report->number().'-'.$photo->id.'.jpg', ['Content-Type' => $photo->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }
}
