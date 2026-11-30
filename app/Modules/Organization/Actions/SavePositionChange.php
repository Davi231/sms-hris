<?php

namespace App\Modules\Organization\Actions;

use App\Models\User;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgPositionVersion;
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

/** ORG-002: jabatan baru (kode unik) atau versi baru bertanggal efektif (nama, unit, level, aktif). Draf sampai diajukan dan disetujui. */
class SavePositionChange
{
    use Idempotent;

    public function __construct(private readonly OrgRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name: string, unit_id: int, level: int, is_active?: bool, effective_from: string, reason?: ?string} $data */
    public function handle(User $actor, ?OrgPosition $position, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?OrgPositionVersion
    {
        try {
            $from = Carbon::parse((string) ($data['effective_from'] ?? ''))->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages(['effective_from' => __('org::org.errors.date_invalid')]);
        }

        $candidate = new OrgPositionVersion([
            'position_id' => $position?->id, 'name' => trim((string) ($data['name'] ?? '')), 'unit_id' => (int) ($data['unit_id'] ?? 0), 'level' => (int) ($data['level'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true), 'effective_from' => $from,
        ]);

        Gate::forUser($actor)->authorize($position ? 'ORG.update' : 'ORG.create', new SimulatedResource($candidate->scopeAttributes(), $actor->getKey(), 'draft'));

        $result = null;

        $this->once('org.position.'.$idempotencyKey, function () use ($actor, $position, $data, $candidate, $expectedVersion, &$result) {
            if ($position === null) {
                $code = strtoupper(trim((string) ($data['code'] ?? '')));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code)) {
                    throw ValidationException::withMessages(['code' => __('org::org.errors.code')]);
                }

                if (OrgPosition::query()->where('code', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => __('org::org.errors.code_taken')]);
                }

                $position = OrgPosition::create(['code' => $code, 'created_by' => $actor->getKey()]);
            } else {
                $position = OrgPosition::query()->lockForUpdate()->findOrFail($position->id);
            }

            $versions = LockRows::byKey(OrgPositionVersion::query()->where('position_id', $position->id));

            if ($versions->isNotEmpty()) {
                RecordVersion::assert($expectedVersion, $versions);
            }

            if ($versions->contains('status', 'in_review')) {
                throw ValidationException::withMessages(['change' => __('org::org.errors.in_review')]);
            }

            $fields = $candidate->only(['name', 'unit_id', 'level', 'is_active', 'effective_from']) + ['change_reason' => isset($data['reason']) && trim($data['reason']) !== '' ? mb_substr(trim($data['reason']), 0, 500) : null, 'last_edited_by' => $actor->getKey()];
            $open = $versions->first(fn ($v) => in_array($v->status, ['draft', 'returned'], true));

            $row = $open ? $open->fill($fields + ['status' => 'draft'])
                : new OrgPositionVersion($fields + ['position_id' => $position->id, 'version' => (int) $versions->max('version') + 1, 'status' => 'draft', 'created_by' => $actor->getKey()]);

            $this->rules->assertChange($row);
            $row->save();

            $this->audit->record('org.position.saved', actor: $actor, object: $position, critical: true, version: $row->version,
                metadata: ['code' => $position->code, 'name' => $row->name, 'unit' => $row->unit_id, 'level' => $row->level, 'active' => $row->is_active, 'effective_from' => $row->effective_from->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }
}
