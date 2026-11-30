<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormText;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Mengakhiri penugasan yang berjalan (hari terakhir mulai hari ini; yang lalu tidak diubah) atau membatalkan yang belum mulai. */
class EndFormAssignment
{
    use DraftLock, Idempotent;

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{ends_on?: ?string, reason?: ?string} $data */
    public function handle(User $actor, FormAssignment $assignment, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?FormAssignment
    {
        Gate::forUser($actor)->authorize('FRM.assign', $assignment);

        $result = null;

        $this->once('frm.end.'.$idempotencyKey, function () use ($actor, $assignment, $data, $expectedVersion, &$result) {
            $this->lockTemplate($assignment->template_id);
            $row = FormAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            RecordVersion::assert($expectedVersion, $row);
            $today = BusinessDate::today();

            if ($row->status !== 'active' || ($row->ends_on !== null && $row->ends_on->toDateString() < $today)) {
                throw ValidationException::withMessages(['assignment' => __('frm::frm.errors.assignment_closed')]);
            }

            $reason = FormText::reason($data['reason'] ?? null);
            $fields = ['end_reason' => $reason, 'ended_by' => $actor->getKey(), 'ended_at' => now()];

            if ($row->starts_on->toDateString() > $today) {
                $fields['status'] = 'cancelled';
            } else {
                $to = empty($data['ends_on']) ? throw ValidationException::withMessages(['ends_on' => __('frm::frm.errors.ends_required')]) : ShiftRules::date($data['ends_on'], 'ends_on');

                if ($to < $today || ($row->ends_on !== null && $to > $row->ends_on->toDateString())) {
                    throw ValidationException::withMessages(['ends_on' => __('frm::frm.errors.ends_range')]);
                }

                $fields['ends_on'] = $to;
            }

            $row->update($fields);
            $this->audit->record('form.assignment.ended', actor: $actor, object: $row, metadata: ['reason' => $reason, 'status' => $row->status, 'ends_on' => $row->ends_on?->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }
}
