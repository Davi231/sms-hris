<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\ParameterDrafts;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** EX-CFG: rollback = versi BARU berisi nilai versi lama yang pernah Approved; melewati alur yang sama, tidak menyentuh versi lain. */
class RollbackParameter
{
    use Idempotent;

    public function __construct(private readonly ParameterDrafts $drafts, private readonly AuditLogger $audit) {}

    public function handle(User $actor, string $key, int $sourceVersion, ?string $effectiveFrom, ?string $reason, string $idempotencyKey): ?SystemParameter
    {
        Gate::forUser($actor)->authorize('CFG.configure');

        $result = null;

        $this->once('cfg.rollback.'.$idempotencyKey, function () use ($actor, $key, $sourceVersion, $effectiveFrom, $reason, &$result) {
            $source = SystemParameter::query()->where('key', $key)->where('version', $sourceVersion)->where('status', 'approved')->first()
                ?? throw ValidationException::withMessages(['version' => __('cfg::cfg.errors.rollback_source')]);

            $row = $this->drafts->upsertOpen($actor, $key, $source->value, $effectiveFrom, $reason ?: __('cfg::cfg.ui.rollback_reason', ['version' => $sourceVersion]), replaceOpen: false, sourceVersion: $sourceVersion);

            $this->audit->record('config.rollback.created', actor: $actor, object: $row, critical: true, version: $row->version,
                metadata: ['key' => $key, 'source_version' => $sourceVersion, 'after' => $row->value]);

            $result = $row;
        });

        return $result;
    }
}
