<?php

namespace App\Modules\Document\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Document\DocumentAccess;
use App\Modules\Document\DocumentCategories;
use App\Modules\Document\Models\DocumentVersion;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyajikan berkas lewat tautan bertanda tangan. Tautan BUKAN kapabilitas: harus login, milik pengguna yang diterbitkan untuknya,
 * dan izin + scope diperiksa ULANG di sini. Akses diaudit (kritis) SEBELUM byte dikirim; audit gagal = tidak ada berkas.
 */
class FileController extends Controller
{
    public function __invoke(Request $request, string $version, DocumentAccess $access, AuditLogger $audit): Response
    {
        $mode = in_array($request->query('mode'), DocumentAccess::MODES, true) ? $request->query('mode') : 'download';

        if (! $request->hasValidSignature()) {
            // Kedaluwarsa atau diubah: minta tautan baru lewat pemeriksaan izin ulang (EX-DOC).
            return response()->view('doc::expired', ['version' => $version, 'mode' => $mode], 403);
        }

        $user = $request->user();
        abort_unless((int) $request->query('u') === $user->getKey(), 403);

        $model = DocumentVersion::query()->with('document')->where('public_id', $version)->firstOrFail();
        $access->authorize($user, $model, $mode);

        try {
            $audit->record($mode === 'preview' ? 'document.previewed' : 'document.downloaded', actor: $user, object: $model->document, critical: true, version: $model->version,
                metadata: ['version' => $model->public_id, 'category' => $model->document->category, 'sha256' => $model->sha256]);
        } catch (AuditFailedException) {
            abort(503, __('doc::doc.errors.audit_unavailable'));
        }

        $mime = DocumentCategories::SAFE_EXTENSIONS[$model->extension][0] ?? 'application/octet-stream';
        $response = Storage::disk('documents')->response($model->storage_path, $model->original_name, ['Content-Type' => $mime], $mode === 'preview' ? 'inline' : 'attachment');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
