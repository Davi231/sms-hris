<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormText;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-FRM Published -> Retired mulai hari ini: tidak ada draf, penugasan, atau laporan baru; versi lama tetap terbaca. */
class RetireFormTemplate
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, FormTemplate $template, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?FormTemplate
    {
        Gate::forUser($actor)->authorize('FRM.publish', $this->access->company());

        $result = null;

        $this->once('frm.retire.'.$idempotencyKey, function () use ($actor, $template, $reason, $expectedVersion, &$result) {
            $locked = $this->lockTemplate($template->id);
            RecordVersion::assert($expectedVersion, $locked);

            if ($locked->status === 'retired') {
                throw ValidationException::withMessages(['template' => __('frm::frm.errors.retired')]);
            }

            $reason = FormText::reason($reason);
            $locked->draft()?->update(['status' => 'discarded', 'discard_reason' => $reason, 'locked_at' => now(), 'last_edited_by' => $actor->getKey()]);
            $locked->update(['status' => 'retired', 'retired_on' => BusinessDate::today(), 'retired_reason' => $reason, 'retired_by' => $actor->getKey()]);
            $this->audit->record('form.template.retired', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
