<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Shift\ShiftAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * WF-ATT Complete → Validated (atau ditolak dengan catatan), satu atau banyak sekaligus: semua atau tidak sama sekali. Peninjau tidak meninjau
 * absensinya sendiri. Anomali tidak otomatis berarti kecurangan; yang ditolak masih dapat diperbaiki lewat koreksi.
 */
class ReviewAttendance
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    /** @param array<int, string> $items id catatan => versi dari formulir (UX-14) @return int|null jumlah yang diputuskan */
    public function handle(User $actor, array $items, string $decision, ?string $note, string $idempotencyKey): ?int
    {
        if ($items === []) {
            Gate::forUser($actor)->authorize('ATT.review');

            throw ValidationException::withMessages(['records' => __('att::att.errors.choose_records')]);
        }

        $records = AttendanceRecord::query()->whereIn('id', array_keys($items))->get();
        abort_if($records->count() !== count($items), 404);
        $records->each(fn (AttendanceRecord $record) => $this->access->authorizeAny($actor, AttendanceAccess::REVIEW, $record));

        $result = null;

        $this->once('att.review.'.$idempotencyKey, function () use ($actor, $items, $decision, $note, &$result) {
            $note = mb_substr(trim((string) $note), 0, 500);
            $state = $decision === 'reject' ? 'rejected' : 'validated';

            if ($state === 'rejected' && $note === '') {
                throw ValidationException::withMessages(['note' => __('att::att.errors.reason_required')]);
            }

            $rows = AttendanceRecord::query()->with('employee')->whereIn('id', array_keys($items))->orderBy('id')->lockForUpdate()->get();

            foreach ($rows as $row) {
                RecordVersion::assert($items[$row->id], $row->withoutRelations());

                $problem = match (true) {
                    $row->employee->user_id === $actor->getKey() => 'own_record',
                    $state === 'validated' && $row->state !== 'complete' => 'not_complete',
                    ! in_array($row->state, ['open', 'complete'], true) => 'reviewed',
                    default => null,
                };

                if ($problem !== null) {
                    throw ValidationException::withMessages(['records' => __('att::att.errors.'.$problem, ['number' => $row->employee->employee_number])]);
                }

                $row->update(['state' => $state, 'needs_review' => false, 'reviewed_by' => $actor->getKey(), 'reviewed_at' => now(), 'review_note' => $note === '' ? null : $note]);
                $this->audit->record($state === 'validated' ? 'attendance.validated' : 'attendance.rejected', actor: $actor, object: $row, critical: true,
                    metadata: ['date' => $row->work_date->toDateString(), 'exceptions' => $row->exceptions, 'note' => $note]);
            }

            $result = $rows->count();
        });

        return $result;
    }
}
