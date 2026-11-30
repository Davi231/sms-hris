<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormText;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** FRM-001: template baru beserta draf versi 1. */
class CreateFormTemplate
{
    use Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{code?: ?string, name?: ?string, description?: ?string} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?FormTemplate
    {
        Gate::forUser($actor)->authorize('FRM.configure', $this->access->company());

        $result = null;

        $this->once('frm.create.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $code = strtoupper(trim((string) ($data['code'] ?? '')));

            if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code) || FormTemplate::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => __('frm::frm.errors.code')]);
            }

            $details = FormText::details($data);

            try {
                $template = FormTemplate::create(['code' => $code, 'status' => 'draft', 'created_by' => $actor->getKey()]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => __('frm::frm.errors.code')]);
            }

            $template->versions()->create($details + ['version' => 1, 'status' => 'draft', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('form.template.created', actor: $actor, object: $template, metadata: ['code' => $code, 'name' => $details['name']]);

            $result = $template->fresh();
        });

        return $result;
    }
}
