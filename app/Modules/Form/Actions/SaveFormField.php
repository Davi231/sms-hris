<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FieldDefinition;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** FRM-001/002: tambah atau ubah field pada draf. Field yang sudah pernah terbit tidak berganti jenis (nilai lama tetap bermakna). */
class SaveFormField
{
    use DraftLock, Idempotent;

    private const MAX_FIELDS = 100; // pagar teknis

    public function __construct(private readonly FormAccess $access, private readonly FieldDefinition $definition, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, FormTemplateVersion $version, ?FormField $field, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?FormField
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.field.'.$idempotencyKey, function () use ($actor, $version, $field, $data, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            $current = $field ? FormField::query()->where('version_id', $draft->id)->lockForUpdate()->find($field->id) : null;

            if ($field !== null && $current === null) {
                throw ValidationException::withMessages(['version' => __('frm::frm.errors.not_draft')]);
            }

            if ($current !== null) {
                RecordVersion::assert($expectedVersion, $current);
            }

            $attributes = $this->definition->attributes($data, $current);
            $all = FormField::query()->whereIn('version_id', $template->versions()->select('id'))->with('version')->get();

            if ($current !== null) {
                $published = $all->first(fn (FormField $f) => $f->key === $current->key && $f->version->status === 'published');

                if ($published !== null && $published->type !== $attributes['type']) {
                    throw ValidationException::withMessages(['type' => __('frm::frm.errors.type_locked')]);
                }

                $current->update($attributes);
            } else {
                if ($draft->fields()->count() >= self::MAX_FIELDS) {
                    throw ValidationException::withMessages(['label' => __('frm::frm.errors.too_many_fields', ['max' => self::MAX_FIELDS])]);
                }

                // Kunci baru tidak memakai ulang kunci yang pernah ada di template ini, agar nilai laporan lama tidak tertukar.
                $current = $draft->fields()->create($attributes + ['key' => FieldDefinition::uniqueKey($attributes['label'], $all->pluck('key')->all()), 'position' => (int) $draft->fields()->reorder()->max('position') + 1]);
            }

            $draft->update(['last_edited_by' => $actor->getKey()]);
            $this->audit->record('form.field.saved', actor: $actor, object: $template, version: $draft->version, metadata: ['field' => $current->key, 'type' => $current->type->value, 'required' => $current->required]);

            $result = $current->fresh();
        });

        return $result;
    }
}
