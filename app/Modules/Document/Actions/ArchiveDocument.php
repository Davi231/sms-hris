<?php

namespace App\Modules\Document\Actions;

use App\Models\User;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** DOC-004: mengarsipkan dokumen (bukan menghapus). Berkas dan versinya tetap ada dan dapat diunduh oleh yang berhak. */
class ArchiveDocument
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Document $document, string $reason, string $idempotencyKey): ?Document
    {
        Gate::forUser($actor)->authorize('DOC.archive', $document);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('doc::doc.errors.reason_required')]);
        }

        $result = null;

        $this->once('doc.archive.'.$idempotencyKey, function () use ($actor, $document, $reason, &$result) {
            $locked = Document::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status === 'archived') {
                throw ValidationException::withMessages(['document' => __('doc::doc.errors.already_archived')]);
            }

            $locked->update(['status' => 'archived']);
            DocumentVersion::query()->where('document_id', $locked->id)->where('status', 'available')->get()->each(fn (DocumentVersion $v) => $v->update(['status' => 'archived']));
            $this->audit->record('document.archived', actor: $actor, object: $locked, critical: true, metadata: ['reason' => mb_substr(trim($reason), 0, 500), 'category' => $locked->category]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
