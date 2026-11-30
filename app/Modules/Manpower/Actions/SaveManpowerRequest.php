<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Models\Project;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Validation\ValidationException;

/**
 * MAN-001: permintaan baru (draf) atau perubahan draf/yang dikembalikan. Pada penggantian, proyek, jabatan, site, dan jumlah mengikuti asalnya;
 * hanya tanggal target dan alasan yang diubah.
 */
class SaveManpowerRequest
{
    use Idempotent;

    public function __construct(private readonly ManpowerRules $rules, private readonly ManpowerAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{project_id?: int, site_id?: ?int, position_id?: int, quantity?: int, target_date?: string, reason?: string, overfill_reason?: ?string} $data */
    public function handle(User $actor, ?ManpowerRequest $request, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ManpowerRequest
    {
        if ($request !== null) {
            $this->access->authorizeWrite($actor, $request);
        }

        if ($request?->type !== 'replacement') {
            $this->access->authorizeWrite($actor, new ManpowerRequest(['project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => ((int) ($data['site_id'] ?? 0)) ?: null]));
        }

        $result = null;

        $this->once('man.save.'.$idempotencyKey, function () use ($actor, $request, $data, $expectedVersion, &$result) {
            $row = $request === null ? new ManpowerRequest(['type' => 'new', 'status' => 'draft', 'version' => 1, 'created_by' => $actor->getKey()])
                : ManpowerRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request !== null) {
                RecordVersion::assert($expectedVersion, $row);
            }

            if (! in_array($row->getAttribute('status'), ['draft', 'returned'], true)) {
                throw ValidationException::withMessages(['request' => __('man::man.errors.not_editable')]);
            }

            if ($row->type !== 'replacement') {
                $row->fill(['project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => ((int) ($data['site_id'] ?? 0)) ?: null,
                    'position_id' => (int) ($data['position_id'] ?? 0), 'quantity' => (int) ($data['quantity'] ?? 0)]);
            }

            $row->fill(['target_date' => ManpowerRules::date($data['target_date'] ?? null), 'reason' => mb_substr(trim((string) ($data['reason'] ?? '')), 0, 500),
                'overfill_reason' => ($data['overfill_reason'] ?? null) ?: null, 'last_edited_by' => $actor->getKey()]);
            Project::query()->lockForUpdate()->find($row->project_id); // berurutan dengan penempatan dan penutupan proyek
            $this->rules->assert($row, $actor);

            if ($row->exists) {
                $row->version++;
            }

            $row->save();
            $summary = ['project' => $row->project_id, 'site' => $row->site_id, 'position' => $row->position_id, 'quantity' => $row->quantity, 'target_date' => $row->target_date->toDateString(),
                'type' => $row->type, 'version' => $row->version] + ($row->overfill_reason ? ['overfill_reason' => $row->overfill_reason] : []);
            ManpowerChange::create(['request_id' => $row->id, 'kind' => 'saved', 'summary' => $summary, 'reason' => $row->reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.saved', actor: $actor, object: $row, critical: true, version: $row->version, metadata: $summary);

            $result = $row->fresh();
        });

        return $result;
    }
}
