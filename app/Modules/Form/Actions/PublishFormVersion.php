<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FieldDefinition;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormText;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * WF-FRM Draft -> Published, berlaku mulai tanggal yang dipilih (tidak mundur, tidak mendahului versi terbit). Izin terpisah FRM.publish;
 * tidak wajib orang kedua (keputusan pemilik proyek 2026-11-29, TODO-DEC-08).
 */
class PublishFormVersion
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly FieldDefinition $definition, private readonly AuditLogger $audit) {}

    /** @param array{effective_from?: ?string, note?: ?string} $data */
    public function handle(User $actor, FormTemplateVersion $version, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?FormTemplateVersion
    {
        Gate::forUser($actor)->authorize('FRM.publish', $this->access->company());

        $result = null;

        $this->once('frm.publish.'.$idempotencyKey, function () use ($actor, $version, $data, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            $fields = $draft->fields()->get();
            RecordVersion::assert($expectedVersion, $draft, $fields);

            if ($fields->isEmpty()) {
                throw ValidationException::withMessages(['fields' => __('frm::frm.errors.no_fields')]);
            }

            // Diperiksa ulang: pagar (mis. jumlah foto) dapat berubah sejak field disimpan.
            foreach ($fields as $field) {
                try {
                    $this->definition->attributes(['type' => $field->type->value, 'label' => $field->label, 'help' => $field->help, 'required' => $field->required, 'max_length' => $field->max_length,
                        'min' => $field->min_value, 'max' => $field->max_value, 'options' => array_column($field->options ?? [], 'label'), 'min_photos' => $field->min_photos, 'max_photos' => $field->max_photos], $field);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['fields' => $field->label.': '.collect($e->errors())->flatten()->first()]);
                }
            }

            $from = ShiftRules::date($data['effective_from'] ?? null, 'effective_from');
            $latest = $template->versions()->reorder()->where('status', 'published')->orderByDesc('effective_from')->first()?->effective_from->toDateString();
            $earliest = max(BusinessDate::today(), $latest ?? '');

            if ($from < $earliest) {
                throw ValidationException::withMessages(['effective_from' => __('frm::frm.errors.effective_from', ['date' => DateText::date($earliest)])]);
            }

            $note = FormText::reason($data['note'] ?? null);
            $draft->update(['status' => 'published', 'effective_from' => $from, 'change_note' => $note, 'published_by' => $actor->getKey(), 'published_at' => now(), 'locked_at' => now()]);
            $template->update(['status' => 'published']);
            $this->audit->record('form.version.published', actor: $actor, object: $template, critical: true, version: $draft->version,
                metadata: ['effective_from' => $from, 'fields' => $fields->pluck('key')->all(), 'note' => $note]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
