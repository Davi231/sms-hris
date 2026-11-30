<?php

namespace App\Modules\Document\Actions;

use App\Models\User;
use App\Modules\Document\Models\DocumentVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** DOC-003: menandai versi sebagai final (mis. kontrak final oleh modul CTR). Setelah itu isinya tidak dapat diubah, ditimpa, atau dihapus. */
class FinalizeDocument
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, DocumentVersion $version, string $idempotencyKey): ?DocumentVersion
    {
        Gate::forUser($actor)->authorize('DOC.update', $version->document);

        $result = null;

        $this->once('doc.finalize.'.$idempotencyKey, function () use ($actor, $version, &$result) {
            $locked = DocumentVersion::query()->lockForUpdate()->findOrFail($version->id);

            if ($locked->status !== 'available') {
                throw ValidationException::withMessages(['version' => __('doc::doc.errors.not_available')]);
            }

            $locked->update(['is_final' => true, 'finalized_at' => now()]);
            $this->audit->record('document.finalized', actor: $actor, object: $locked, critical: true, version: $locked->version, metadata: ['sha256' => $locked->sha256, 'document' => $locked->document->public_id]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
