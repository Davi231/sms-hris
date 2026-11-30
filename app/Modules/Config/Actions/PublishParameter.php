<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\ParameterChecks;
use App\Modules\Config\Parameters;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Validated -> Approved (berlaku pada tanggal efektif). Parameter kritis wajib disetujui orang lain dari pengubah terakhir
 * (ApprovalEngine::approve); parameter tidak kritis boleh oleh pemegang CFG.publish (TODO-DEC-08: kebijakan persetujuan).
 * Tidak ada baris lama yang diubah: versi sebelumnya otomatis menjadi Retired saat versi ini berlaku.
 */
class PublishParameter
{
    use Idempotent;

    public function __construct(
        private readonly ParameterChecks $checks, private readonly Parameters $parameters, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, SystemParameter $row, string $idempotencyKey): ?SystemParameter
    {
        Gate::forUser($actor)->authorize('CFG.publish');

        $result = null;

        $this->once('cfg.publish.'.$idempotencyKey, function () use ($actor, $row, &$result) {
            $locked = SystemParameter::query()->lockForUpdate()->findOrFail($row->id);

            if ($locked->status !== 'validated') {
                throw ValidationException::withMessages(['version' => __('cfg::cfg.errors.not_validated')]);
            }

            if ($this->parameters->definition($locked->key)['critical']) {
                $this->engine->approve($locked, $actor);
            }

            $this->checks->assert($locked);

            $before = $this->parameters->get($locked->key, $locked->effective_from);
            $locked->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()]);

            $this->audit->record('config.approved', actor: $actor, object: $locked, critical: true, version: $locked->version, metadata: [
                'key' => $locked->key, 'before' => $before, 'after' => $locked->value, 'effective_from' => $locked->effective_from->toDateString(),
            ]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
