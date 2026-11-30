<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** ASM-001: rubrik baru atau versi baru. Bobot harus tepat 100%. */
class SaveAssessmentTemplate
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code?: mixed, name?: mixed, criteria?: mixed} $data  criteria: baris "Nama | bobot | nilai maksimum" */
    public function handle(User $actor, ?AssessmentTemplate $template, array $data, string $idempotencyKey): ?AssessmentTemplate
    {
        Gate::forUser($actor)->authorize($template === null ? 'ASM.create' : 'ASM.update', new SimulatedResource([]));

        $result = null;

        $this->once('asm.template.'.$idempotencyKey, function () use ($actor, $template, $data, &$result) {
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '' || mb_strlen($name) > 120) {
                AsmRules::fail('name', 'name');
            }

            $criteria = [];

            foreach (preg_split('/\r\n|\r|\n/', (string) ($data['criteria'] ?? '')) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $parts = array_map('trim', explode('|', $line));
                [$label, $weight, $max] = [$parts[0] ?? '', str_replace(',', '.', $parts[1] ?? ''), $parts[2] ?? '5'];

                if ($label === '' || mb_strlen($label) > 150 || ! is_numeric($weight) || (float) $weight <= 0 || ! ctype_digit($max) || (int) $max < 1 || (int) $max > 100) {
                    AsmRules::fail('criteria', 'criteria');
                }

                $criteria[] = ['name' => $label, 'weight' => (float) $weight, 'max_score' => (int) $max];
            }

            if ($criteria === [] || count($criteria) > 20 || (int) round(array_sum(array_column($criteria, 'weight')) * 100) !== 10000) {
                AsmRules::fail('criteria', 'weight_total');
            }

            if ($template === null) {
                $code = strtoupper(trim((string) ($data['code'] ?? '')));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code) || AssessmentTemplate::query()->where('code', $code)->exists()) {
                    AsmRules::fail('code', 'code');
                }

                $row = AssessmentTemplate::create(['code' => $code, 'name' => $name, 'status' => 'active', 'current_version' => 1, 'created_by' => $actor->getKey()]);
            } else {
                $row = AssessmentTemplate::query()->lockForUpdate()->findOrFail($template->id);
                $row->update(['name' => $name, 'current_version' => $row->current_version + 1]);
            }

            foreach ($criteria as $i => $criterion) {
                $row->criteria($row->current_version)->create($criterion + ['version' => $row->current_version, 'position' => $i + 1]);
            }

            $this->audit->record('assessment.template.saved', actor: $actor, object: $row, critical: true, version: $row->current_version);
            $result = $row->fresh();
        });

        return $result;
    }
}
