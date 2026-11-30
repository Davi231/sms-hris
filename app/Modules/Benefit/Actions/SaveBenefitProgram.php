<?php

namespace App\Modules\Benefit\Actions;

use App\Models\User;
use App\Modules\Benefit\BenefitRules;
use App\Modules\Benefit\Models\BenefitProgram;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** BEN-002: program baru atau versi parameter baru bertanggal efektif; versi lama tetap (BEN-004). */
class SaveBenefitProgram
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?BenefitProgram
    {
        Gate::forUser($actor)->authorize('BEN.manage', new SimulatedResource([]));

        $result = null;

        $this->once('ben.program.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $code = strtoupper(trim((string) ($data['code'] ?? '')));
            $name = trim((string) ($data['name'] ?? ''));

            if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code) || $name === '' || ! in_array($data['basis'] ?? null, ['basic', 'gross'], true)) {
                BenefitRules::fail('code', 'program');
            }

            $values = ['effective_from' => ShiftRules::date($data['effective_from'] ?? null, 'effective_from'), 'basis' => $data['basis']];

            foreach (['employee_percent' => 100, 'employer_percent' => 100, 'employee_fixed' => 999999999, 'employer_fixed' => 999999999] as $field => $max) {
                $values[$field] = BenefitRules::number($data[$field] ?? 0, $field, $max);
            }

            $values['basis_cap'] = trim((string) ($data['basis_cap'] ?? '')) === '' ? null : BenefitRules::number($data['basis_cap'], 'basis_cap', 999999999999);
            $program = BenefitProgram::query()->where('code', $code)->lockForUpdate()->first() ?? BenefitProgram::create(['code' => $code, 'name' => mb_substr($name, 0, 120), 'status' => 'active']);
            $program->update(['name' => mb_substr($name, 0, 120)]);
            $version = $program->versions()->create($values + ['version' => (int) $program->versions()->reorder()->max('version') + 1, 'created_by' => $actor->getKey()]);
            $this->audit->record('benefit.program.saved', actor: $actor, object: $program, critical: true, version: $version->version, metadata: $values);
            $result = $program->fresh();
        });

        return $result;
    }
}
