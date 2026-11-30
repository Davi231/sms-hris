<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Assignment\AssignmentAccess;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\FillReader;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Validation\ValidationException;

/**
 * Menautkan penempatan ke permintaan yang disetujui: proyek, jabatan, dan site cocok; belum dibatalkan; masih berlaku pada tanggal target;
 * belum tertaut ke permintaan mana pun; kursi belum habis dipesan; pelaku boleh melihat penempatan itu. Baris penempatan dikunci.
 */
class LinkFill
{
    use Idempotent;

    public function __construct(
        private readonly ManpowerAccess $access,
        private readonly FillReader $fills,
        private readonly AssignmentAccess $assignments,
        private readonly AccessEvaluator $evaluator,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, ManpowerRequest $request, int $assignmentId, string $idempotencyKey): ?ManpowerFill
    {
        $this->access->authorizeWrite($actor, $request);

        $result = null;

        $this->once('man.link.'.$idempotencyKey, function () use ($actor, $request, $assignmentId, &$result) {
            $locked = ManpowerRequest::query()->lockForUpdate()->findOrFail($request->id);
            $row = Assignment::query()->lockForUpdate()->find($assignmentId);
            $fail = fn (string $key) => throw ValidationException::withMessages(['assignment_id' => __('man::man.errors.'.$key)]);

            if ($locked->getAttribute('status') !== 'approved') {
                $fail('not_open');
            }

            // Penempatan di luar penglihatan pelaku diperlakukan sama dengan yang tidak ada.
            if ($row === null || ! $this->evaluator->simulate($actor, 'ASN.view', $this->assignments->subject($row, 'ASN.view'))->allowed
                || $row->cancelled_at !== null || $row->project_id !== $locked->project_id || $row->position_id !== $locked->position_id
                || ($locked->site_id !== null && $row->site_id !== $locked->site_id) || $row->end_date->toDateString() < $locked->target_date->toDateString()) {
                $fail('assignment_mismatch');
            }

            if (ManpowerFill::query()->where('assignment_id', $row->id)->whereNull('unlinked_at')->exists()) {
                $fail('already_linked');
            }

            if ($this->fills->linked($locked)->withStatus('open')->distinct()->count('employee_id') >= $this->fills->required($locked)) {
                $fail('seats_taken');
            }

            $link = ManpowerFill::create(['request_id' => $locked->id, 'assignment_id' => $row->id, 'linked_by' => $actor->getKey(), 'linked_at' => now()]);
            ManpowerChange::create(['request_id' => $locked->id, 'kind' => 'linked', 'summary' => ['assignment' => $row->id], 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.linked', actor: $actor, object: $locked, critical: true, metadata: ['assignment' => $row->id]);

            $result = $link;
        });

        return $result;
    }
}
