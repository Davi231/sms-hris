<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;

/** MAN-002: mengajukan ke approval (jenis man.request, tahap MAN.review). Hanya pembuat/pengubah terakhir; aturan diperiksa ulang. */
class SubmitManpowerRequest
{
    use Idempotent;

    public function __construct(private readonly ManpowerRules $rules, private readonly ManpowerAccess $access, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, ManpowerRequest $request, string $idempotencyKey): ?ApprovalRequest
    {
        $this->access->authorizeWrite($actor, $request);

        $result = null;

        $this->once('man.submit.'.$idempotencyKey, function () use ($actor, $request, $idempotencyKey, &$result) {
            $locked = ManpowerRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->rules->assert($locked, null);
            $label = $locked->number().' · '.$locked->project->code.' · '.__('man::man.ui.seats', ['count' => $locked->quantity]);
            $result = $this->engine->submit($locked, 'man.request', $actor, $label, 'man.engine.'.$idempotencyKey);
        });

        return $result;
    }
}
