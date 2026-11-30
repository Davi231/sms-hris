<?php

namespace App\Modules\Organization\Actions;

use App\Models\User;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Organization\OrgRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concerns\LockRows;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ORG-001: membuat unit baru (versi 1) atau mengubah unit lewat VERSI baru bertanggal efektif (nama, induk, aktif/nonaktif).
 * Hasilnya draf; berlaku setelah diajukan dan disetujui. Satu versi terbuka per unit: draf/returned diubah di tempat, in_review ditolak.
 */
class SaveUnitChange
{
    use Idempotent;

    public function __construct(private readonly OrgRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{code?: string, type?: string, name: string, parent_unit_id?: ?int, is_active?: bool, effective_from: string, reason?: ?string} $data */
    public function handle(User $actor, ?OrgUnit $unit, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?OrgUnitVersion
    {
        $candidate = new OrgUnitVersion([
            'unit_id' => $unit?->id, 'name' => trim((string) ($data['name'] ?? '')), 'parent_unit_id' => $data['parent_unit_id'] ?? null, 'is_active' => (bool) ($data['is_active'] ?? true),
            'effective_from' => $this->date($data['effective_from'] ?? null),
        ]);

        Gate::forUser($actor)->authorize($unit ? 'ORG.update' : 'ORG.create', new SimulatedResource($candidate->scopeAttributes(), $actor->getKey(), 'draft'));

        $result = null;

        $this->once('org.unit.'.$idempotencyKey, function () use ($actor, $unit, $data, $candidate, $expectedVersion, &$result) {
            if ($unit === null) {
                $this->assertNewUnit($data);
                $unit = OrgUnit::create(['code' => strtoupper(trim($data['code'])), 'type' => $data['type'], 'created_by' => $actor->getKey()]);
            } else {
                $unit = OrgUnit::query()->lockForUpdate()->findOrFail($unit->id);
            }

            $versions = LockRows::byKey(OrgUnitVersion::query()->where('unit_id', $unit->id));

            if ($versions->isNotEmpty()) {
                RecordVersion::assert($expectedVersion, $versions);
            }

            if ($versions->contains('status', 'in_review')) {
                throw ValidationException::withMessages(['change' => __('org::org.errors.in_review')]);
            }

            $fields = $candidate->only(['name', 'parent_unit_id', 'is_active', 'effective_from']) + ['change_reason' => $this->reason($data['reason'] ?? null), 'last_edited_by' => $actor->getKey()];
            $open = $versions->first(fn ($v) => in_array($v->status, ['draft', 'returned'], true));

            if ($open) {
                $open->fill($fields + ['status' => 'draft']);
                $row = $open;
            } else {
                $row = new OrgUnitVersion($fields + ['unit_id' => $unit->id, 'version' => (int) $versions->max('version') + 1, 'status' => 'draft', 'created_by' => $actor->getKey()]);
            }

            $this->rules->assertChange($row->setRelation('unit', $unit));
            $row->save();

            $this->audit->record('org.unit.saved', actor: $actor, object: $unit, critical: true, version: $row->version,
                metadata: ['code' => $unit->code, 'name' => $row->name, 'parent' => $row->parent_unit_id, 'active' => $row->is_active, 'effective_from' => $row->effective_from->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }

    private function assertNewUnit(array $data): void
    {
        $code = strtoupper(trim((string) ($data['code'] ?? '')));

        if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code)) {
            throw ValidationException::withMessages(['code' => __('org::org.errors.code')]);
        }

        if (OrgUnit::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => __('org::org.errors.code_taken')]);
        }

        if (! in_array($data['type'] ?? '', OrgUnit::TYPES, true)) {
            throw ValidationException::withMessages(['type' => __('org::org.errors.type')]);
        }
    }

    private function date(?string $date): Carbon
    {
        try {
            return Carbon::parse((string) $date)->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages(['effective_from' => __('org::org.errors.date_invalid')]);
        }
    }

    private function reason(?string $reason): ?string
    {
        return $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
    }
}
