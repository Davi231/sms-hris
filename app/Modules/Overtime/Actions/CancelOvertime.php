<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menunggu: ditarik pengaju lewat approval. Sudah disetujui dan belum diekspor: dibatalkan pemegang OVT.review yang bukan pemiliknya, dengan
 * alasan. Yang sudah diekspor tidak diubah di sini: koreksinya lewat penyesuaian payroll (aturan 8).
 */
class CancelOvertime
{
    use Idempotent;

    private const REVERSIBLE = ['approved', 'realized', 'verified'];

    public function __construct(private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, OvertimeRequest $request, ?string $reason, string $idempotencyKey): ?OvertimeRequest
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('ovt::ovt.errors.reason_required')]);
        }

        if ($request->getAttribute('status') === 'in_review') {
            $approval = ApprovalRequest::query()->where('subject_type', OvertimeRequest::class)->where('subject_id', $request->id)->latest('id')->firstOrFail();

            return $this->engine->cancel($approval, $actor, $reason, 'ovt.withdraw.'.$idempotencyKey) === null ? null : $request->fresh();
        }

        if (! in_array($request->getAttribute('status'), self::REVERSIBLE, true)) {
            throw ValidationException::withMessages(['request' => __('ovt::ovt.errors.not_cancellable')]);
        }

        Gate::forUser($actor)->authorize('OVT.review', $request);

        if ($request->employee->user_id === $actor->getKey()) {
            throw new AuthorizationException(__('ovt::ovt.errors.own'));
        }

        $result = null;

        $this->once('ovt.reverse.'.$idempotencyKey, function () use ($actor, $request, $reason, &$result) {
            Employee::query()->lockForUpdate()->find($request->employee_id);
            $row = OvertimeRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! in_array($row->getAttribute('status'), self::REVERSIBLE, true)) {
                throw ValidationException::withMessages(['request' => __('ovt::ovt.errors.not_cancellable')]);
            }

            $row->fill(['status' => 'cancelled', 'cancelled_by' => $actor->getKey(), 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500)])->save();
            $this->audit->record('overtime.request.reversed', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }
}
