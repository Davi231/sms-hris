<?php

namespace App\Modules\Document\Jobs;

use App\Modules\Document\Models\DocumentVersion;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\Scanning\ScanResult;
use App\Modules\Notification\Notifier;
use App\Support\Audit\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Quarantine -> Available | Rejected. Gagal memindai = tetap di karantina (fail closed); pemindaian ulang oleh
 * `documents:scan-pending`. Menjalankan job dua kali tidak mengubah versi yang sudah diputuskan.
 */
class ScanDocumentVersion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $versionId) {}

    public function handle(MalwareScanner $scanner, AuditLogger $audit, Notifier $notifier): void
    {
        $version = DocumentVersion::query()->with('document')->find($this->versionId);

        if ($version === null || $version->status !== 'quarantine' || $version->storage_path === null) {
            return;
        }

        $result = $this->scan($scanner, $version);

        if ($result->status === 'error') {
            $version->update(['scan_engine' => $result->engine, 'scan_result' => 'error', 'scan_detail' => $result->detail, 'scanned_at' => now()]);
            $audit->record('document.scan.failed', actor: $version->uploaded_by, object: $version, critical: false, metadata: ['detail' => $result->detail]);

            return;
        }

        DB::transaction(function () use ($version, $result, $audit) {
            $locked = DocumentVersion::query()->lockForUpdate()->find($version->id);

            if ($locked->status !== 'quarantine') {
                return;
            }

            $fields = ['scan_engine' => $result->engine, 'scan_result' => $result->status, 'scan_detail' => $result->detail, 'scanned_at' => now()];

            if ($result->isClean()) {
                DocumentVersion::query()->where('document_id', $locked->document_id)->where('id', '!=', $locked->id)->where('status', 'available')->get()
                    ->each(fn (DocumentVersion $old) => $old->update(['status' => 'superseded']));
                $locked->update($fields + ['status' => 'available']);
                $locked->document->update(['current_version_id' => $locked->id]);
                $audit->record('document.scanned', actor: $locked->uploaded_by, object: $locked, critical: false, version: $locked->version, metadata: ['engine' => $result->engine]);

                return;
            }

            Storage::disk('documents')->delete($locked->storage_path);
            $locked->update($fields + ['status' => 'rejected', 'storage_path' => null]);
            $audit->record('document.rejected', actor: $locked->uploaded_by, object: $locked, critical: false, version: $locked->version,
                metadata: ['detail' => $result->detail, 'sha256' => $locked->sha256, 'engine' => $result->engine]);
        });

        $version->refresh();

        if ($version->status === 'rejected') {
            // Pemberitahuan hanya memuat kategori, bukan nama berkas (BR-07); kegagalan notifikasi tidak membatalkan apa pun.
            $notifier->notify('document.rejected', [$version->uploaded_by], ['type' => __('doc::doc.categories.'.$version->document->category)],
                ['route' => 'documents.show', 'params' => [$version->document->public_id]], "docrej:{$version->public_id}");
        }
    }

    private function scan(MalwareScanner $scanner, DocumentVersion $version): ScanResult
    {
        $tmp = tempnam(sys_get_temp_dir(), 'doc');

        try {
            $stream = Storage::disk('documents')->readStream($version->storage_path);
            $out = fopen($tmp, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);

            return $scanner->scan($tmp, $version->extension);
        } catch (Throwable $e) {
            return ScanResult::error('scanner', mb_substr($e->getMessage(), 0, 190));
        } finally {
            @unlink($tmp);
        }
    }
}
