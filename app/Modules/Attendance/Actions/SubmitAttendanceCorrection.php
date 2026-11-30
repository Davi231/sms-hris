<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\AttendanceIntegrations;
use App\Modules\Attendance\LocalTime;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftReader;
use App\Modules\Shift\ShiftRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ATT-003: ajukan koreksi jam masuk dan/atau keluar dengan alasan dan bukti, untuk diri sendiri (ATT.submit) atau atas nama orang lain
 * (ATT.correct). Tidak mengubah apa pun sampai disetujui (jenis att.correction). Satu permintaan tertunda per karyawan per tanggal.
 */
class SubmitAttendanceCorrection
{
    use Idempotent;

    public function __construct(
        private readonly ShiftAccess $access, private readonly ShiftReader $shifts, private readonly PrivateFiles $files, private readonly Parameters $parameters,
        private readonly ApprovalEngine $engine, private readonly AuditLogger $audit, private readonly AttendanceIntegrations $integrations,
    ) {}

    /** @param array{employee_id?: ?int, work_date?: string, clock_in?: ?string, clock_out?: ?string, reason?: ?string, evidence?: mixed} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?AttendanceCorrection
    {
        $own = Employee::query()->where('user_id', $actor->getKey())->value('id');
        $employeeId = (int) ($data['employee_id'] ?? 0) ?: (int) $own;
        $isOwn = $own !== null && $employeeId === (int) $own;

        if ($isOwn) {
            Gate::forUser($actor)->authorize('ATT.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
        } elseif (! collect(AttendanceAccess::CORRECT)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(AttendanceAccess::CORRECT[0]);
        }

        $date = ShiftRules::date($data['work_date'] ?? null, 'work_date');
        $shift = $this->shifts->on($employeeId, $date);
        $covering = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employeeId)->covering($date)->with('site')->get();
        $placement = $covering->firstWhere('id', $shift?->assignment_id) ?? $covering->first();

        if (! $isOwn && $placement !== null) {
            $this->access->authorizeAny($actor, AttendanceAccess::CORRECT, $placement);
        }

        $result = null;
        $stored = null;

        try {
            $this->once('att.correction.'.$idempotencyKey, function () use ($actor, $data, $employeeId, $date, $shift, $placement, $idempotencyKey, &$result, &$stored) {
                Employee::query()->lockForUpdate()->find($employeeId);

                if ($placement === null) {
                    $this->fail('work_date', 'no_placement');
                }

                $zone = $placement->site->timezone;

                if ($date > now($zone)->toDateString()) {
                    $this->fail('work_date', 'future');
                }

                if ($this->integrations->onLeave($employeeId, $date)) {
                    $this->fail('work_date', 'on_leave');
                }

                [$in, $out] = $this->times($data, $date, $zone, $employeeId, $shift?->kind === 'shift' ? $shift->starts_at : null);
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($reason === '') {
                    $this->fail('reason', 'reason_required');
                }

                if (AttendanceCorrection::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->whereIn('status', ['draft', 'in_review'])->exists()) {
                    $this->fail('work_date', 'pending');
                }

                $file = $data['evidence'] ?? null;

                if ($file === null && $this->parameters->get('att.correction_evidence_required')) { // TODO-DEC-02
                    $this->fail('evidence', 'evidence_required');
                }

                $stored = $file === null ? null : $this->files->evidence($file, 'evidence');

                $correction = AttendanceCorrection::create([
                    'employee_id' => $employeeId, 'assignment_id' => $placement->id, 'project_id' => $placement->project_id, 'site_id' => $placement->site_id, 'work_date' => $date, 'timezone' => $zone,
                    'requested_in_at' => $in, 'requested_out_at' => $out, 'reason' => mb_substr($reason, 0, 500), 'evidence_path' => $stored['path'] ?? null, 'evidence_mime' => $stored['mime'] ?? null,
                    'evidence_sha256' => $stored['sha256'] ?? null, 'status' => 'draft', 'version' => 1, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(),
                ]);

                $label = $correction->number().' · '.$placement->site->code.' · '.$date;
                $this->engine->submit($correction, 'att.correction', $actor, $label, 'att.engine.'.$idempotencyKey);
                $this->audit->record('attendance.correction.submitted', actor: $actor, object: $correction, critical: true, metadata: ['date' => $date, 'reason' => $reason]);

                $result = $correction->fresh();
            });
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null);

            throw $e;
        }

        return $result;
    }

    /** @param array<string, mixed> $data @return array{0: ?\Illuminate\Support\Carbon, 1: ?\Illuminate\Support\Carbon} */
    private function times(array $data, string $date, string $zone, int $employeeId, $shiftStart): array
    {
        [$rawIn, $rawOut] = [trim((string) ($data['clock_in'] ?? '')), trim((string) ($data['clock_out'] ?? ''))];

        if ($rawIn === '' && $rawOut === '') {
            $this->fail('clock_in', 'time_needed');
        }

        foreach (['clock_in' => $rawIn, 'clock_out' => $rawOut] as $field => $raw) {
            if ($raw !== '' && ! LocalTime::valid($raw)) {
                $this->fail($field, 'time');
            }
        }

        $in = $rawIn === '' ? null : LocalTime::on($date, $rawIn, $zone, $shiftStart);
        $recorded = AttendanceRecord::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->first();
        $out = $rawOut === '' ? null : LocalTime::after($date, $rawOut, $zone, $in ?? $recorded?->clock_in_at ?? $shiftStart ?? LocalTime::on($date, '00:00', $zone));

        foreach (['clock_in' => $in, 'clock_out' => $out] as $field => $at) {
            if ($at !== null && $at->gt(now())) {
                $this->fail($field, 'future');
            }
        }

        return [$in, $out];
    }

    private function fail(string $field, string $reason): never
    {
        throw ValidationException::withMessages([$field => __('att::att.errors.'.$reason)]);
    }
}
