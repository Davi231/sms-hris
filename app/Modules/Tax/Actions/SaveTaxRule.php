<?php

namespace App\Modules\Tax\Actions;

use App\Models\User;
use App\Modules\Shift\ShiftRules;
use App\Modules\Tax\Models\TaxRule;
use App\Modules\Tax\TaxRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** TAX-002: draf versi aturan; berlaku setelah diaktifkan orang lain. */
class SaveTaxRule
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?TaxRule
    {
        Gate::forUser($actor)->authorize('TAX.calculate', new SimulatedResource([]));

        $result = null;

        $this->once('tax.rule.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $method = $data['method'] ?? null;
            $percent = str_replace(',', '.', trim((string) ($data['percent'] ?? '')));
            $note = trim((string) ($data['note'] ?? ''));

            if (! in_array($method, TaxRule::METHODS, true) || $note === '' || ($method === 'flat_percent' && (! is_numeric($percent) || (float) $percent < 0 || (float) $percent > 100))) {
                TaxRules::fail('method', 'rule');
            }

            $row = TaxRule::create(['version' => (int) TaxRule::query()->max('version') + 1, 'method' => $method, 'percent' => $method === 'flat_percent' ? (float) $percent : null, 'note' => mb_substr($note, 0, 500),
                'effective_from' => ShiftRules::date($data['effective_from'] ?? null, 'effective_from'), 'status' => 'draft', 'created_by' => $actor->getKey()]);
            $this->audit->record('tax.rule.saved', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['method' => $method]);
            $result = $row;
        });

        return $result;
    }
}
