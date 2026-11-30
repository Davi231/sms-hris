<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveRequestDay;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menunggu: ditarik pengaju (atau pemegang APR.cancel) lewat approval. Sudah disetujui: dibalik oleh pemegang LEV.review dalam scope yang bukan
 * pemilik cuti, dengan alasan; saldo dikembalikan dan tanggalnya bebas lagi (keputusan final dikoreksi lewat reversal, aturan 5).
 */
class CancelLeaveRequest
{
    use Idempotent;

    public function __construct(private readonly ApprovalEngine $engine, private readonly LeaveLedger $ledger, private readonly AuditLogger $audit) {}

    public function handle(User $actor, LeaveRequest $request, ?string $reason, string $idempotencyKey): ?LeaveRequest
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('lev::lev.errors.reason_required')]);
        }

        if ($request->status() === 'in_review') {
            $approval = ApprovalRequest::query()->where('subject_type', LeaveRequest::class)->where('subject_id', $request->id)->latest('id')->firstOrFail();

            return $this->engine->cancel($approval, $actor, $reason, 'lev.withdraw.'.$idempotencyKey) === null ? null : $request->fresh();
        }

        if ($request->status() !== 'approved') {
            throw ValidationException::withMessages(['request' => __('lev::lev.errors.not_cancellable')]);
        }

        Gate::forUser($actor)->authorize('LEV.review', $request);

        if ($request->employee->user_id === $actor->getKey()) {
            throw new AuthorizationException(__('lev::lev.errors.own_leave'));
        }

        $result = null;

        $this->once('lev.reverse.'.$idempotencyKey, function () use ($actor, $request, $reason, &$result) {
            Employee::query()->lockForUpdate()->find($request->employee_id);
            $row = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($row->status() !== 'approved') {
                throw ValidationException::withMessages(['request' => __('lev::lev.errors.not_cancellable')]);
            }

            $row->fill(['status' => 'cancelled', 'cancelled_by' => $actor->getKey(), 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500)])->save();
            LeaveRequestDay::query()->where('request_id', $row->id)->update(['active_key' => null]);
            $this->ledger->move($row, 'restore', $actor->getKey(), mb_substr($reason, 0, 500));
            $this->audit->record('leave.request.reversed', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['reason' => $reason, 'days' => $row->days]);

            $result = $row->fresh();
        });

        return $result;
    }
}
