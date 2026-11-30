<?php

namespace App\Modules\Document\Actions;

use App\Models\User;
use App\Modules\Document\Jobs\ScanDocumentVersion;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Modules\Document\UploadValidator;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * DOC-003: versi baru dokumen. Versi lama tetap Available sampai versi baru lolos pemindaian (lalu menjadi Superseded);
 * dokumen yang sudah punya versi final (kontrak) tidak menerima versi baru: koreksi lewat dokumen/transaksi baru.
 */
class UploadNewVersion
{
    use Idempotent;

    public function __construct(private readonly UploadValidator $validator, private readonly UploadDocument $upload, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Document $document, UploadedFile $file, string $idempotencyKey): ?DocumentVersion
    {
        Gate::forUser($actor)->authorize('DOC.update', $document);

        $info = $this->validator->validate($file, $document->category);
        $result = null;

        $this->once('doc.version.'.$idempotencyKey, function () use ($actor, $document, $file, $info, &$result) {
            $locked = Document::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['file' => __('doc::doc.errors.archived')]);
            }

            if (DocumentVersion::query()->where('document_id', $locked->id)->where('is_final', true)->exists()) {
                throw ValidationException::withMessages(['file' => __('doc::doc.errors.final')]);
            }

            $path = $this->upload->path();
            Storage::disk('documents')->put($path, fopen($file->getRealPath(), 'rb'));

            try {
                $number = (int) DocumentVersion::query()->where('document_id', $locked->id)->max('version') + 1;
                $version = $this->upload->createVersion($locked, $number, $info, $path, $actor);
                $this->audit->record('document.version.uploaded', actor: $actor, object: $locked, critical: true, version: $number,
                    metadata: ['version' => $version->public_id, 'sha256' => $info['sha256'], 'size' => $info['size']]);
            } catch (Throwable $e) {
                Storage::disk('documents')->delete($path);

                throw $e;
            }

            DB::afterCommit(fn () => ScanDocumentVersion::dispatch($version->id));
            $result = $version;
        });

        return $result;
    }
}
