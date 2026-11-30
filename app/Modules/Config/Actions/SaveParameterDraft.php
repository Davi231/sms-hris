<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\ParameterDrafts;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** CFG-001/002: membuat draf versi baru atau mengubah versi terbuka. Tidak berlaku sebelum Validated dan Approved. */
class SaveParameterDraft
{
    use Idempotent;

    public function __construct(private readonly ParameterDrafts $drafts, private readonly AuditLogger $audit) {}

    /** @return SystemParameter|null null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, string $key, mixed $rawValue, ?string $effectiveFrom, ?string $reason, string $idempotencyKey): ?SystemParameter
    {
        Gate::forUser($actor)->authorize('CFG.configure');

        $result = null;

        $this->once('cfg.draft.'.$idempotencyKey, function () use ($actor, $key, $rawValue, $effectiveFrom, $reason, &$result) {
            $row = $this->drafts->upsertOpen($actor, $key, $rawValue, $effectiveFrom, $reason, replaceOpen: true);

            $this->audit->record('config.draft.saved', actor: $actor, object: $row, critical: true, version: $row->version,
                metadata: ['key' => $key, 'after' => $row->value, 'effective_from' => $row->effective_from->toDateString()]);

            $result = $row;
        });

        return $result;
    }
}
