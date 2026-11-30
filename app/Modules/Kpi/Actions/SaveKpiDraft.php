<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** KPI-001: nama dan keterangan draf. */
class SaveKpiDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{name?: ?string, description?: ?string} $data */
    public function handle(User $actor, KpiTemplateVersion $version, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?KpiTemplateVersion
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.draft.save.'.$idempotencyKey, function () use ($actor, $version, $data, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            RecordVersion::assert($expectedVersion, $draft);
            $description = trim((string) ($data['description'] ?? ''));
            $draft->update(['name' => KpiRules::text($data['name'] ?? null, 'name', 120), 'description' => $description === '' ? null : mb_substr($description, 0, 500), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.draft.saved', actor: $actor, object: $template, version: $draft->version);

            $result = $draft->fresh();
        });

        return $result;
    }
}
