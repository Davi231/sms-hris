<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\LocalTime;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveReader;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Shift\ShiftReader;
use App\Modules\Shift\ShiftRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * OVT-001/002: karyawan mengajukan lembur sendiri (atau mengirim ulang yang dikembalikan). Bentrok dengan lembur lain dan hari cuti ditolak;
 * tumpang tindih dengan shift hanya DITANDAI (jam shift tidak dihitung sebagai lembur). Boleh sampai `ovt.backdate_max_days` hari sesudah
 * tanggalnya (keputusan pemilik proyek 2026-11-29, TODO-DEC-02). Batas jam menurut hukum belum ditetapkan (TODO-DEC-04).
 */
class SubmitOvertime
{
    use Idempotent;

    public function __construct(
        private readonly ShiftReader $shifts, private readonly LeaveReader $leave, private readonly Parameters $parameters, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit,
    ) {}

    /** @param array{work_date?: string, start_time?: string, end_time?: string, reason?: ?string} $data  employee selalu milik pelaku */
    public function handle(User $actor, ?OvertimeRequest $existing, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?OvertimeRequest
    {
        Gate::forUser($actor)->authorize('OVT.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));

        $result = null;

        $this->once('ovt.submit.'.$idempotencyKey, function () use ($actor, $existing, $data, $idempotencyKey, $expectedVersion, &$result) {
            $employee = Employee::query()->where('user_id', $actor->getKey())->lockForUpdate()->first();

            if ($employee?->status !== 'active') {
                $this->fail('employee_id', 'employee');
            }

            $current = $existing ? OvertimeRequest::query()->lockForUpdate()->where('employee_id', $employee->id)->findOrFail($existing->id) : null;

            if ($current !== null) {
                RecordVersion::assert($expectedVersion, $current);

                if ($current->status() !== 'returned') {
                    $this->fail('request', 'not_returned');
                }
            }

            $date = ShiftRules::date($data['work_date'] ?? null, 'work_date');
            [$startText, $endText] = [(string) ($data['start_time'] ?? ''), (string) ($data['end_time'] ?? '')];

            foreach (['start_time' => $startText, 'end_time' => $endText] as $field => $time) {
                if (! LocalTime::valid($time)) {
                    $this->fail($field, 'time');
                }
            }

            if ($startText === $endText) {
                $this->fail('end_time', 'same_time');
            }

            $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering($date)->with('site')->orderBy('id')->first();
            $zone = $placement?->site->timezone ?? BusinessDate::zone();
            $start = LocalTime::on($date, $startText, $zone);
            $end = LocalTime::after($date, $endText, $zone, $start);
            $minutes = (int) $start->diffInMinutes($end);
            $max = (int) $this->parameters->get('ovt.max_minutes_per_request'); // TODO-DEC-04

            if ($minutes > $max) {
                $this->fail('end_time', 'too_long', ['minutes' => $max]);
            }

            $earliest = now($zone)->subDays((int) $this->parameters->get('ovt.backdate_max_days'))->toDateString(); // TODO-DEC-02

            if ($date < $earliest) {
                $this->fail('work_date', 'backdate', ['date' => DateText::date($earliest)]);
            }

            $reason = trim((string) ($data['reason'] ?? ''));

            if ($reason === '') {
                $this->fail('reason', 'reason_required');
            }

            if ($this->leave->approved([$employee->id], $date, $date)->isNotEmpty()) {
                $this->fail('work_date', 'on_leave');
            }

            $clash = OvertimeRequest::query()->where('employee_id', $employee->id)->whereIn('status', OvertimeRequest::LIVE)->when($current !== null, fn ($q) => $q->where('id', '!=', $current->id))
                ->where('planned_start', '<', $end)->where('planned_end', '>', $start)->first(); // dijaga kunci karyawan di atas

            if ($clash !== null) {
                $this->fail('start_time', 'overlap', ['number' => $clash->number()]);
            }

            $flags = [];
            $overlapsShift = $this->shifts->between($employee->id, $start->copy()->subDays(2)->toDateString(), $end->copy()->addDay()->toDateString())
                ->contains(fn ($s) => $s->kind === 'shift' && $s->starts_at->lt($end) && $s->ends_at->gt($start));

            if ($overlapsShift) {
                $flags[] = 'overlaps_shift';
            }

            if (now()->gt($start)) {
                $flags[] = 'late_submission';
            }

            $request = $current ?? new OvertimeRequest(['employee_id' => $employee->id, 'created_by' => $actor->getKey(), 'version' => 0]);
            $request->fill([
                'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id, 'work_date' => $date, 'timezone' => $zone, 'planned_start' => $start, 'planned_end' => $end,
                'planned_minutes' => $minutes, 'reason' => mb_substr($reason, 0, 500), 'flags' => $flags, 'status' => 'draft', 'version' => $request->version + 1, 'decision_note' => null,
                'last_edited_by' => $actor->getKey(),
            ])->save();

            $label = $request->number().' · '.$date.' · '.__('ovt::ovt.ui.minutes', ['count' => $minutes]);
            $this->engine->submit($request, 'ovt.request', $actor, $label, 'ovt.engine.'.$idempotencyKey);
            $this->audit->record('overtime.request.submitted', actor: $actor, object: $request, critical: true, version: $request->version,
                metadata: ['employee' => $employee->id, 'date' => $date, 'minutes' => $minutes, 'flags' => $flags]);

            $result = $request->fresh();
        });

        return $result;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('ovt::ovt.errors.'.$reason, $params)]);
    }
}
