<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * LEV-001: memberi saldo untuk satu periode kepada satu atau beberapa karyawan (semua atau tidak sama sekali). Periode jenis yang sama tidak
 * bertumpang tindih. Tidak kepada diri sendiri. Akrual otomatis dan sisa yang dibawa belum diputuskan (TODO-DEC-02).
 */
class GrantLeaveBalance
{
    use Idempotent;

    public const MAX_DAYS = 366;

    public function __construct(private readonly LeaveAccess $access, private readonly LeaveLedger $ledger, private readonly AuditLogger $audit) {}

    /** @param array{employee_ids?: list<int>, leave_type_id?: int, period_start?: string, period_end?: string, days?: int, reason?: ?string} $data @return int|null jumlah karyawan */
    public function handle(User $actor, array $data, string $idempotencyKey): ?int
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($data['employee_ids'] ?? []))));
        $employees = Employee::query()->whereIn('id', $ids)->orderBy('id')->get();
        Gate::forUser($actor)->authorize('LEV.update');
        abort_if($employees->count() !== count($ids), 404);
        $employees->each(fn (Employee $e) => Gate::forUser($actor)->authorize('LEV.update', $this->access->employee($e)));

        $result = null;

        $this->once('lev.grant.'.$idempotencyKey, function () use ($actor, $data, $ids, &$result) {
            $employees = Employee::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $from = ShiftRules::date($data['period_start'] ?? null, 'period_start');
            $to = ShiftRules::date($data['period_end'] ?? null, 'period_end');
            $days = (int) ($data['days'] ?? 0);
            $reason = trim((string) ($data['reason'] ?? ''));
            $type = LeaveType::query()->find((int) ($data['leave_type_id'] ?? 0));
            $errors = [];

            if ($employees->isEmpty()) {
                $errors['employee_ids'] = __('lev::lev.errors.choose_employees');
            }

            if ($type?->status !== 'active' || ! $type->uses_balance) {
                $errors['leave_type_id'] = __('lev::lev.errors.type_balance');
            }

            if ($to < $from) {
                $errors['period_end'] = __('lev::lev.errors.period');
            }

            if ($days < 1 || $days > self::MAX_DAYS) {
                $errors['days'] = __('lev::lev.errors.grant_days', ['max' => self::MAX_DAYS]);
            }

            if ($reason === '') {
                $errors['reason'] = __('lev::lev.errors.reason_required');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($employees as $employee) {
                if ($employee->user_id === $actor->getKey()) {
                    throw ValidationException::withMessages(['employee_ids' => __('lev::lev.errors.own_balance')]);
                }

                if (LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)->exists()) {
                    throw ValidationException::withMessages(['employee_ids' => __('lev::lev.errors.period_taken', ['number' => $employee->employee_number])]);
                }

                $balance = LeaveBalance::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'period_start' => $from, 'period_end' => $to, 'created_by' => $actor->getKey()]);
                $this->ledger->entitle($balance, 'grant', $days, mb_substr($reason, 0, 500), $actor->getKey());
                $this->audit->record('leave.balance.granted', actor: $actor, object: $balance, critical: true, metadata: ['employee' => $employee->id, 'type' => $type->code, 'days' => $days, 'from' => $from, 'to' => $to, 'reason' => $reason]);
            }

            $result = $employees->count();
        });

        return $result;
    }
}
