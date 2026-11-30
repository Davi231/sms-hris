<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormText;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** Membuang draf dengan alasan; barisnya disimpan sebagai riwayat. */
class DiscardFormDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, FormTemplateVersion $version, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?FormTemplateVersion
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.discard.'.$idempotencyKey, function () use ($actor, $version, $reason, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            RecordVersion::assert($expectedVersion, $draft);
            $reason = FormText::reason($reason);
            $draft->update(['status' => 'discarded', 'discard_reason' => $reason, 'locked_at' => now(), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('form.draft.discarded', actor: $actor, object: $template, version: $draft->version, metadata: ['reason' => $reason]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
