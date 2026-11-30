<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Attendance\LocalTime;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Employee\Models\Employee;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Overtime\OvertimeCalculator;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * OVT-003: mencatat realisasi (pemilik, atau pemegang OVT.review atas namanya). Diambil dari absensi bila mencakup lembur itu (isian manual
 * diabaikan); bila tidak, jam diisi sendiri dengan bukti. Boleh diulang sampai diverifikasi.
 */
class RealizeOvertime
{
    use Idempotent;

    public function __construct(private readonly OvertimeCalculator $calculator, private readonly PrivateFiles $files, private readonly AuditLogger $audit) {}

    /** @param array{start_time?: ?string, end_time?: ?string, evidence?: mixed, note?: ?string} $data */
    public function handle(User $actor, OvertimeRequest $request, array $data, string $idempotencyKey): ?OvertimeRequest
    {
        if ($request->employee->user_id === $actor->getKey()) {
            Gate::forUser($actor)->authorize('OVT.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
        } else {
            Gate::forUser($actor)->authorize('OVT.review', $request);
        }

        $result = null;
        $stored = null;

        try {
            $this->once('ovt.realize.'.$idempotencyKey, function () use ($actor, $request, $data, &$result, &$stored) {
                Employee::query()->lockForUpdate()->find($request->employee_id);
                $row = OvertimeRequest::query()->lockForUpdate()->findOrFail($request->id);

                if (! in_array($row->getAttribute('status'), ['approved', 'realized'], true)) {
                    $this->fail('request', 'not_realizable');
                }

                $note = trim((string) ($data['note'] ?? ''));
                $measured = $this->calculator->fromAttendance($row);

                if ($measured !== null) {
                    $fields = ['actual_start' => $measured['start'], 'actual_end' => $measured['end'], 'actual_source' => 'attendance',
                        'counted_minutes' => $measured['counted'], 'excess_minutes' => $measured['excess'], 'evidence_path' => null, 'evidence_mime' => null, 'evidence_sha256' => null];
                } else {
                    [$startText, $endText] = [(string) ($data['start_time'] ?? ''), (string) ($data['end_time'] ?? '')];

                    foreach (['start_time' => $startText, 'end_time' => $endText] as $field => $time) {
                        if (! LocalTime::valid($time)) {
                            $this->fail($field, 'time_needed');
                        }
                    }

                    $date = $row->work_date->toDateString();
                    $start = LocalTime::on($date, $startText, $row->timezone, $row->planned_start);
                    $end = LocalTime::after($date, $endText, $row->timezone, $start);

                    if ($end->gt(now())) {
                        $this->fail('end_time', 'future');
                    }

                    ['counted' => $counted, 'excess' => $excess] = $this->calculator->fromTimes($row, $start, $end);

                    if ($counted === 0) {
                        $this->fail('start_time', 'no_overlap');
                    }

                    $file = $data['evidence'] ?? null;

                    if ($file === null && $row->evidence_path === null) {
                        $this->fail('evidence', 'evidence_required');
                    }

                    $stored = $file === null ? null : $this->files->evidence($file, 'evidence', 'overtime', 'overtime');
                    $fields = ['actual_start' => $start, 'actual_end' => $end, 'actual_source' => 'manual', 'counted_minutes' => $counted, 'excess_minutes' => $excess]
                        + ($stored ? ['evidence_path' => $stored['path'], 'evidence_mime' => $stored['mime'], 'evidence_sha256' => $stored['sha256']] : []);
                }

                // Isian manual padahal hari itu ada absensi (mis. sudah clock out): pemeriksa diberi tahu.
                $flags = array_values(array_diff($row->flags, ['attendance_not_covering']));

                if ($fields['actual_source'] === 'manual' && $this->calculator->hasRecordOnDate($row)) {
                    $flags[] = 'attendance_not_covering';
                }

                $row->fill($fields + ['flags' => $flags, 'status' => 'realized', 'realization_note' => $note === '' ? null : mb_substr($note, 0, 500), 'realized_by' => $actor->getKey(), 'realized_at' => now()])->save();
                $this->audit->record('overtime.realized', actor: $actor, object: $row, critical: true,
                    metadata: ['source' => $row->actual_source, 'counted' => $row->counted_minutes, 'excess' => $row->excess_minutes, 'shift_entry_ids' => $this->calculator->shiftVersions($row)]);

                $result = $row->fresh();
            });
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null, 'overtime');

            throw $e;
        }

        return $result;
    }

    private function fail(string $field, string $reason): never
    {
        throw ValidationException::withMessages([$field => __('ovt::ovt.errors.'.$reason)]);
    }
}
