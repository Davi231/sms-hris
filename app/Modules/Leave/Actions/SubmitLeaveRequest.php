<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\LeaveDays;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveRequestDay;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Shift\ShiftRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * LEV-002: mengajukan (atau mengirim ulang yang dikembalikan). Karyawan untuk dirinya sendiri (LEV.submit), HR atas nama karyawan (LEV.create).
 * Diperiksa sebelum disimpan: tanggal, tumpang tindih cuti, hari yang sudah berabsensi, dan saldo. Saldo DICADANGKAN sejak diajukan
 * (keputusan pemilik proyek 2026-11-28, TODO-DEC-02); baris karyawan dan saldo dikunci sehingga dua pengajuan tidak membuat saldo negatif.
 */
class SubmitLeaveRequest
{
    use Idempotent;

    public function __construct(
        private readonly LeaveAccess $access, private readonly LeaveDays $days, private readonly LeaveLedger $ledger, private readonly PrivateFiles $files,
        private readonly Parameters $parameters, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit,
    ) {}

    /** @param array{employee_id?: ?int, leave_type_id?: ?int, start_date?: string, end_date?: string, reason?: ?string, attachment?: mixed} $data */
    public function handle(User $actor, ?LeaveRequest $existing, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?LeaveRequest
    {
        $own = Employee::query()->where('user_id', $actor->getKey())->value('id');
        $employeeId = $existing?->employee_id ?? ((int) ($data['employee_id'] ?? 0) ?: (int) $own);
        $isOwn = $own !== null && $employeeId === (int) $own;

        if ($isOwn) {
            Gate::forUser($actor)->authorize('LEV.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
        } else {
            Gate::forUser($actor)->authorize('LEV.create');
            $subject = Employee::query()->findOrFail($employeeId);
            Gate::forUser($actor)->authorize('LEV.create', $this->access->employee($subject));
        }

        $result = null;
        $stored = null;

        try {
            $this->once('lev.submit.'.$idempotencyKey, function () use ($actor, $existing, $data, $employeeId, $isOwn, $idempotencyKey, $expectedVersion, &$result, &$stored) {
                $employee = Employee::query()->lockForUpdate()->find($employeeId);
                $current = $existing ? LeaveRequest::query()->lockForUpdate()->findOrFail($existing->id) : null;

                if ($current !== null) {
                    RecordVersion::assert($expectedVersion, $current);

                    if ($current->status() !== 'returned') {
                        $this->fail('request', 'not_returned');
                    }
                }

                if ($employee?->status !== 'active') {
                    $this->fail('employee_id', 'employee');
                }

                $from = ShiftRules::date($data['start_date'] ?? null, 'start_date');
                $to = ShiftRules::date($data['end_date'] ?? null, 'end_date');
                $max = (int) $this->parameters->get('lev.max_days_per_request'); // TODO-DEC-02

                if ($to < $from || Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= $max) {
                    $this->fail('end_date', 'range', ['days' => $max]);
                }

                $earliest = BusinessDate::now()->subDays((int) $this->parameters->get('lev.backdate_max_days'))->toDateString(); // TODO-DEC-02

                if ($isOwn && $from < $earliest) {
                    $this->fail('start_date', 'backdate', ['date' => DateText::date($earliest)]);
                }

                $type = LeaveType::query()->where('status', 'active')->find((int) ($data['leave_type_id'] ?? 0)) ?? $this->fail('leave_type_id', 'type');
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($reason === '') {
                    $this->fail('reason', 'reason_required');
                }

                $dates = $this->days->count($employee->id, $from, $to);

                if ($dates === []) {
                    $this->fail('start_date', 'no_days');
                }

                $worked = AttendanceRecord::query()->where('employee_id', $employee->id)->where('state', '!=', 'rejected')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->get()
                    ->first(fn (AttendanceRecord $r) => in_array($r->work_date->toDateString(), $dates, true));

                if ($worked !== null) {
                    $this->fail('start_date', 'worked', ['date' => DateText::date($worked->work_date)]);
                }

                $keys = array_map(fn (string $date) => $employee->id.':'.$date, $dates);
                $taken = LeaveRequestDay::query()->whereIn('active_key', $keys)->lockForUpdate()->orderBy('date')->first();

                if ($taken !== null) {
                    $this->fail('start_date', 'overlap', ['date' => DateText::date($taken->date)]);
                }

                $balance = null;

                if ($type->uses_balance) {
                    $balance = LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->whereDate('period_start', '<=', $from)->whereDate('period_end', '>=', $to)
                        ->lockForUpdate()->first() ?? $this->fail('leave_type_id', 'no_balance');
                    $available = $this->ledger->summary($balance)['available'];

                    if ($available < count($dates)) {
                        $this->fail('leave_type_id', 'insufficient', ['available' => $available, 'days' => count($dates)]);
                    }
                }

                $file = $data['attachment'] ?? null;

                if ($file === null && $type->requires_attachment && $current?->attachment_path === null) {
                    $this->fail('attachment', 'attachment_required');
                }

                $stored = $file === null ? null : $this->files->evidence($file, 'attachment', 'leave', 'leave');
                $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering($from)->first();

                $request = $current ?? new LeaveRequest(['employee_id' => $employee->id, 'created_by' => $actor->getKey(), 'version' => 0]);
                $request->fill([
                    'leave_type_id' => $type->id, 'balance_id' => $balance?->id, 'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id, 'start_date' => $from, 'end_date' => $to,
                    'days' => count($dates), 'reason' => mb_substr($reason, 0, 500), 'status' => 'draft', 'version' => $request->version + 1, 'decision_note' => null, 'last_edited_by' => $actor->getKey(),
                ] + ($stored ? ['attachment_path' => $stored['path'], 'attachment_mime' => $stored['mime'], 'attachment_sha256' => $stored['sha256']] : []))->save();

                foreach ($dates as $index => $date) {
                    LeaveRequestDay::create(['request_id' => $request->id, 'employee_id' => $employee->id, 'version' => $request->version, 'date' => $date, 'active_key' => $keys[$index]]);
                }

                $this->ledger->move($request, 'reserve', $actor->getKey());
                $label = $request->number().' · '.$type->code.' · '.__('lev::lev.ui.day_count', ['count' => count($dates)]);
                $this->engine->submit($request, 'lev.request', $actor, $label, 'lev.engine.'.$idempotencyKey);
                $this->audit->record('leave.request.submitted', actor: $actor, object: $request, critical: true, version: $request->version,
                    metadata: ['employee' => $employee->id, 'type' => $type->code, 'from' => $from, 'to' => $to, 'days' => count($dates)]);

                $result = $request->fresh();
            });
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null, 'leave');

            throw $e;
        }

        return $result;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('lev::lev.errors.'.$reason, $params)]);
    }
}
