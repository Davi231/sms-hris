<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** KPI-001: template baru beserta draf versi 1. */
class CreateKpiTemplate
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{code?: ?string, name?: ?string, description?: ?string} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?KpiTemplate
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.template.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $code = strtoupper(trim((string) ($data['code'] ?? '')));

            if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code) || KpiTemplate::query()->where('code', $code)->exists()) {
                KpiRules::fail('code', 'code');
            }

            $name = KpiRules::text($data['name'] ?? null, 'name', 120);
            $description = trim((string) ($data['description'] ?? ''));

            try {
                $template = KpiTemplate::create(['code' => $code, 'status' => 'draft', 'created_by' => $actor->getKey()]);
            } catch (UniqueConstraintViolationException) {
                KpiRules::fail('code', 'code');
            }

            $template->versions()->create(['version' => 1, 'status' => 'draft', 'name' => $name, 'description' => $description === '' ? null : mb_substr($description, 0, 500),
                'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.template.created', actor: $actor, object: $template, metadata: ['code' => $code, 'name' => $name]);

            $result = $template->fresh();
        });

        return $result;
    }
}
