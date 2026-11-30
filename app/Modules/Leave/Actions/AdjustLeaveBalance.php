<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Penyesuaian hak (tambah atau kurang) dengan alasan. Saldo tersedia tidak boleh menjadi negatif. Tidak untuk diri sendiri. */
class AdjustLeaveBalance
{
    use Idempotent;

    public function __construct(private readonly LeaveAccess $access, private readonly LeaveLedger $ledger, private readonly AuditLogger $audit) {}

    public function handle(User $actor, LeaveBalance $balance, int $days, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?LeaveBalance
    {
        Gate::forUser($actor)->authorize('LEV.update', $this->access->employee($balance->employee));

        $result = null;

        $this->once('lev.adjust.'.$idempotencyKey, function () use ($actor, $balance, $days, $reason, $expectedVersion, &$result) {
            $row = LeaveBalance::query()->lockForUpdate()->findOrFail($balance->id);
            RecordVersion::assert($expectedVersion, $row->entries()->get());
            $reason = trim((string) $reason);
            $errors = [];

            if ($row->employee->user_id === $actor->getKey()) {
                $errors['days'] = __('lev::lev.errors.own_balance');
            } elseif ($days === 0 || abs($days) > GrantLeaveBalance::MAX_DAYS) {
                $errors['days'] = __('lev::lev.errors.adjust_days');
            } elseif ($this->ledger->summary($row)['available'] + $days < 0) {
                $errors['days'] = __('lev::lev.errors.below_zero');
            }

            if ($reason === '') {
                $errors['reason'] = __('lev::lev.errors.reason_required');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->ledger->entitle($row, 'adjust', $days, mb_substr($reason, 0, 500), $actor->getKey());
            $this->audit->record('leave.balance.adjusted', actor: $actor, object: $row, critical: true, metadata: ['days' => $days, 'reason' => $reason]);

            $result = $row;
        });

        return $result;
    }
}
