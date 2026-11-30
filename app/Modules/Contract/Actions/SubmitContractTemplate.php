<?php

namespace App\Modules\Contract\Actions;

use App\Models\User;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\Models\TemplateVersion;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Ajukan versi template untuk disahkan HR/legal (orang lain). */
class SubmitContractTemplate
{
    use Idempotent;

    public function __construct(private readonly ContractAccess $access, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, TemplateVersion $version, string $idempotencyKey): ?TemplateVersion
    {
        Gate::forUser($actor)->authorize('CTR.submit', $this->access->company());

        $result = null;

        $this->once('ctr.template.submit.'.$idempotencyKey, function () use ($actor, $version, $idempotencyKey, &$result) {
            $locked = TemplateVersion::query()->lockForUpdate()->findOrFail($version->id);

            if (! in_array($locked->status(), ['draft', 'returned'], true)) {
                ContractAccess::fail('body', 'in_review');
            }

            $locked->update(['last_edited_by' => $actor->getKey()]);
            $this->engine->submit($locked, 'ctr.template', $actor, $locked->template->code.' v'.$locked->version, 'ctr.template.engine.'.$idempotencyKey);
            $result = $locked->fresh();
        });

        return $result;
    }
}
