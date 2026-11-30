<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** FRM-004: versi draf baru, disalin dari versi terbit terakhir (kunci field dipertahankan). */
class StartFormDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, FormTemplate $template, string $idempotencyKey): ?FormTemplateVersion
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.draft.'.$idempotencyKey, function () use ($actor, $template, &$result) {
            $locked = $this->lockTemplate($template->id);

            if ($locked->status === 'retired') {
                throw ValidationException::withMessages(['template' => __('frm::frm.errors.retired')]);
            }

            if ($locked->draft() !== null) {
                throw ValidationException::withMessages(['template' => __('frm::frm.errors.draft_exists')]);
            }

            $published = $locked->versions()->reorder()->where('status', 'published')->orderByDesc('version')->first();
            $source = $published ?? $locked->versions()->reorder()->orderByDesc('version')->firstOrFail();
            $draft = $locked->versions()->create(['version' => (int) $locked->versions()->max('version') + 1, 'status' => 'draft', 'name' => $source->name, 'description' => $source->description,
                'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            $published?->fields->each(fn (FormField $f) => $draft->fields()->create($f->only(['key', 'label', 'type', 'required', 'help', 'max_length', 'min_value', 'max_value', 'options', 'min_photos', 'max_photos', 'position'])));
            $this->audit->record('form.draft.created', actor: $actor, object: $locked, version: $draft->version, metadata: ['from' => $published?->version]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
