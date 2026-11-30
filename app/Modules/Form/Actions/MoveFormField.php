<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormField;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Urutan field pada draf, satu langkah naik atau turun. */
class MoveFormField
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, FormField $field, string $direction, string $idempotencyKey, ?string $expectedVersion = null): ?FormField
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.move.'.$idempotencyKey, function () use ($actor, $field, $direction, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($field->version);
            $fields = $draft->fields()->get();
            RecordVersion::assert($expectedVersion, $fields);
            $index = $fields->search(fn (FormField $f) => $f->id === $field->id);
            $other = $index === false ? null : $fields->get($index + ($direction === 'up' ? -1 : 1));

            if ($other === null) {
                throw ValidationException::withMessages(['version' => __('frm::frm.errors.cannot_move')]);
            }

            $current = $fields[$index];
            [$a, $b] = [$current->position, $other->position];
            $current->update(['position' => $b]);
            $other->update(['position' => $a]);
            $this->audit->record('form.field.moved', actor: $actor, object: $template, version: $draft->version, metadata: ['field' => $current->key, 'direction' => $direction]);

            $result = $current->fresh();
        });

        return $result;
    }
}
