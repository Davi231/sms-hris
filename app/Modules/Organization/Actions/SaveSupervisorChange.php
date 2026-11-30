<?php

namespace App\Modules\Organization\Actions;

use App\Models\User;
use App\Modules\Organization\Models\OrgSupervisorLink;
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
 * ORG-003: atasan seorang bawahan mulai tanggal efektif (supervisor null = tanpa atasan). Siklus hierarki ditolak (UAT-ORG),
 * termasuk siklus tidak langsung dan pada tanggal efektif mendatang. Satu versi terbuka per bawahan.
 */
class SaveSupervisorChange
{
    use Idempotent;

    public function __construct(private readonly OrgRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{subject_user_id: int, supervisor_user_id: ?int, effective_from: string, reason?: ?string} $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?OrgSupervisorLink
    {
        try {
            $from = Carbon::parse((string) ($data['effective_from'] ?? ''))->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages(['effective_from' => __('org::org.errors.date_invalid')]);
        }

        $subjectId = (int) ($data['subject_user_id'] ?? 0);
        $supervisorId = ($data['supervisor_user_id'] ?? null) ? (int) $data['supervisor_user_id'] : null;

        Gate::forUser($actor)->authorize('ORG.update', new SimulatedResource(['subject_user_id' => $subjectId], $actor->getKey(), 'draft'));

        $result = null;

        $this->once('org.supervisor.'.$idempotencyKey, function () use ($actor, $data, $subjectId, $supervisorId, $from, $expectedVersion, &$result) {
            // Kunci baris induk lebih dulu: dua simpanan untuk orang yang sama berurutan, juga saat ia belum punya baris atasan.
            User::withTrashed()->lockForUpdate()->find($subjectId);
            $links = LockRows::byKey(OrgSupervisorLink::query()->where('subject_user_id', $subjectId));
            RecordVersion::assert($expectedVersion, OrgSupervisorLink::openChanges());

            if ($links->contains('status', 'in_review')) {
                throw ValidationException::withMessages(['change' => __('org::org.errors.in_review')]);
            }

            $fields = ['supervisor_user_id' => $supervisorId, 'effective_from' => $from, 'change_reason' => isset($data['reason']) && trim($data['reason']) !== '' ? mb_substr(trim($data['reason']), 0, 500) : null, 'last_edited_by' => $actor->getKey()];
            $open = $links->first(fn ($l) => in_array($l->status, ['draft', 'returned'], true));

            $row = $open ? $open->fill($fields + ['status' => 'draft'])
                : new OrgSupervisorLink($fields + ['subject_user_id' => $subjectId, 'status' => 'draft', 'created_by' => $actor->getKey()]);

            $this->rules->assertChange($row);
            $row->save();

            $this->audit->record('org.supervisor.saved', actor: $actor, object: $row, critical: true,
                metadata: ['subject' => $subjectId, 'supervisor' => $supervisorId, 'effective_from' => $from->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }
}
