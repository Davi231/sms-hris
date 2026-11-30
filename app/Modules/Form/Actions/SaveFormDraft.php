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

/** Nama dan keterangan draf. */
class SaveFormDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{name?: ?string, description?: ?string} $data */
    public function handle(User $actor, FormTemplateVersion $version, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?FormTemplateVersion
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.details.'.$idempotencyKey, function () use ($actor, $version, $data, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            RecordVersion::assert($expectedVersion, $draft);
            $draft->update(FormText::details($data) + ['last_edited_by' => $actor->getKey()]);
            $this->audit->record('form.draft.saved', actor: $actor, object: $template, version: $draft->version, metadata: ['name' => $draft->name]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
