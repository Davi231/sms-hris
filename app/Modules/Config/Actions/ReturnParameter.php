<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Validated -> Draft oleh pemegang CFG.publish, dengan alasan (Returned -> Draft pada status bersama). */
class ReturnParameter
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, SystemParameter $row, string $reason, string $idempotencyKey): ?SystemParameter
    {
        Gate::forUser($actor)->authorize('CFG.publish');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('cfg::cfg.errors.reason_required')]);
        }

        $result = null;

        $this->once('cfg.return.'.$idempotencyKey, function () use ($actor, $row, $reason, &$result) {
            $locked = SystemParameter::query()->lockForUpdate()->findOrFail($row->id);

            if ($locked->status !== 'validated') {
                throw ValidationException::withMessages(['version' => __('cfg::cfg.errors.not_validated')]);
            }

            $locked->update(['status' => 'draft', 'validated_by' => null, 'validated_at' => null, 'return_reason' => mb_substr(trim($reason), 0, 500)]);
            $this->audit->record('config.returned', actor: $actor, object: $locked, critical: true, version: $locked->version, metadata: ['key' => $locked->key]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
