<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Menghapus field dari DRAF (belum pernah dipakai laporan). Field pada versi terbit tetap ada (EX-FRM). */
class RemoveFormField
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, FormField $field, string $idempotencyKey, ?string $expectedVersion = null, ?string $reason = null): ?FormTemplateVersion
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.remove.'.$idempotencyKey, function () use ($actor, $field, $expectedVersion, $reason, &$result) {
            [$template, $draft] = $this->lockDraft($field->version);
            $fields = $draft->fields()->get();
            RecordVersion::assert($expectedVersion, $fields);
            $target = $fields->firstWhere('id', $field->id) ?? throw ValidationException::withMessages(['version' => __('frm::frm.errors.not_draft')]);
            $target->delete();
            $fields->reject(fn (FormField $f) => $f->id === $target->id)->values()->each(fn (FormField $f, int $i) => $f->position === $i + 1 ?: $f->update(['position' => $i + 1]));
            $draft->update(['last_edited_by' => $actor->getKey()]);
            $this->audit->record('form.field.removed', actor: $actor, object: $template, version: $draft->version, metadata: ['field' => $target->key, 'reason' => $reason]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
