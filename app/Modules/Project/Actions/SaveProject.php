<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Project\ProjectRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PRO-001: proyek baru (draf, hanya untuk klien Active) atau perubahan. Draf/returned/ditolak/dibatalkan: semua isian kecuali kode. Proyek Active: nama, PIC, dan akhir periode
 * (dengan riwayat); Closing: hanya PIC. In review dan Closed tidak diubah. Kode unik dan tidak berubah.
 * TODO-DEC-01: format kode, akhir periode wajib, dan kolom yang boleh diubah per status adalah nilai sementara.
 */
class SaveProject
{
    use Idempotent;

    public function __construct(private readonly ProjectRules $rules, private readonly AuditLogger $audit, private readonly ProjectIntegrations $integrations) {}

    /** @param array{code?: string, name: string, client_id?: int, service_type_id?: int, start_date?: string, end_date?: string, pic_user_id?: ?int} $data */
    public function handle(User $actor, ?Project $project, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Project
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project ?? new SimulatedResource([], $actor->getKey(), 'draft'));

        $result = null;

        $this->once('pro.save.'.$idempotencyKey, function () use ($actor, $project, $data, $expectedVersion, &$result) {
            if ($project === null) {
                $code = strtoupper(trim((string) ($data['code'] ?? '')));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code)) {
                    throw ValidationException::withMessages(['code' => __('pro::pro.errors.code')]);
                }

                if (Project::query()->where('code', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => __('pro::pro.errors.code_taken')]);
                }

                $row = new Project([
                    'code' => $code, 'name' => trim((string) ($data['name'] ?? '')), 'client_id' => (int) ($data['client_id'] ?? 0), 'service_type_id' => (int) ($data['service_type_id'] ?? 0),
                    'start_date' => ProjectRules::date($data['start_date'] ?? null, 'start_date'), 'end_date' => ProjectRules::date($data['end_date'] ?? null, 'end_date'),
                    'pic_user_id' => ($data['pic_user_id'] ?? null) ?: null, 'status' => 'draft', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(),
                ]);
                $this->rules->assertProject($row, checkClient: true);
                $row->save();
                ProjectChange::create(['project_id' => $row->id, 'kind' => 'status', 'summary' => ['from' => null, 'to' => 'draft'], 'actor_id' => $actor->getKey()]);
                $this->audit->record('project.created', actor: $actor, object: $row, critical: true, metadata: ['code' => $code, 'client' => $row->client_id]);

                return $result = $row->fresh();
            }

            $row = Project::query()->lockForUpdate()->findOrFail($project->id);
            RecordVersion::assert($expectedVersion, $row);
            $allowed = match ($row->status) {
                'draft', 'returned', 'rejected', 'cancelled' => ['name', 'client_id', 'service_type_id', 'start_date', 'end_date', 'pic_user_id'],
                'active' => ['name', 'end_date', 'pic_user_id'],
                'closing' => ['pic_user_id'],
                default => throw ValidationException::withMessages(['project' => __('pro::pro.errors.not_editable')]),
            };

            $before = $row->only($allowed);
            $incoming = array_intersect_key($data, array_flip($allowed));
            foreach (['start_date', 'end_date'] as $field) {
                if (isset($incoming[$field])) {
                    $incoming[$field] = ProjectRules::date($incoming[$field], $field);
                }
            }

            $row->fill($incoming + ['last_edited_by' => $actor->getKey()]);
            if (in_array($row->status, ['rejected', 'cancelled'], true)) {
                $row->status = 'draft';
            }
            $this->rules->assertProject($row, checkClient: $row->isDirty('client_id'));

            if ($row->status === 'active' && $row->isDirty('end_date') && $row->end_date->toDateString() < BusinessDate::today()) {
                throw ValidationException::withMessages(['end_date' => __('pro::pro.errors.date_past')]);
            }

            if ($row->isDirty('end_date') && $this->integrations->beyondEndDate($row->id, $row->end_date->toDateString()) > 0) {
                throw ValidationException::withMessages(['end_date' => __('pro::pro.errors.end_before_assignments')]);
            }

            $changed = array_keys(array_filter($allowed ? array_flip($allowed) : [], fn ($i, $f) => $row->isDirty($f), ARRAY_FILTER_USE_BOTH));
            $row->save();

            if ($changed !== []) {
                $summary = [];
                foreach ($changed as $field) {
                    $fmt = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
                    $summary[$field] = ['before' => $fmt($before[$field] ?? null), 'after' => $fmt($row->{$field})];
                }
                ProjectChange::create(['project_id' => $row->id, 'kind' => 'profile', 'summary' => $summary, 'actor_id' => $actor->getKey()]);
                $this->audit->record('project.updated', actor: $actor, object: $row, critical: true, metadata: ['fields' => $changed]);
            }

            $result = $row->fresh();
        });

        return $result;
    }
}
