<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\ParameterChecks;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Draft -> Validated: tipe/rentang, tanggal efektif tidak di masa lalu, tidak bentrok dengan versi Approved lain. */
class ValidateParameter
{
    use Idempotent;

    public function __construct(private readonly ParameterChecks $checks, private readonly AuditLogger $audit) {}

    public function handle(User $actor, SystemParameter $row, string $idempotencyKey): ?SystemParameter
    {
        Gate::forUser($actor)->authorize('CFG.configure');

        $result = null;

        $this->once('cfg.validate.'.$idempotencyKey, function () use ($actor, $row, &$result) {
            $locked = SystemParameter::query()->lockForUpdate()->findOrFail($row->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['version' => __('cfg::cfg.errors.not_draft')]);
            }

            $this->checks->assert($locked);

            $locked->update(['status' => 'validated', 'validated_by' => $actor->id, 'validated_at' => now(), 'return_reason' => null]);
            $this->audit->record('config.validated', actor: $actor, object: $locked, critical: true, version: $locked->version, metadata: ['key' => $locked->key]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
