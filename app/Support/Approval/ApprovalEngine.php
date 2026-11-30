<?php

namespace App\Support\Approval;

use App\Models\User;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Events\ApprovalTaskAssigned;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Approval\SlotResolver;
use App\Modules\Approval\WorkflowResolver;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mesin approval bersama (kontrak A2, diperluas di tempat: tidak ada versi kedua).
 *
 * - approve(): aturan inti yang dipakai semua modul (pembuat tidak menyetujui transaksinya sendiri).
 * - submit()/decide()/cancel(): alur workflow F.3: In Review -> Approved/Rejected/Returned/Cancelled.
 *
 * Jaminan: workflow disimpan sebagai snapshot saat diajukan; baris pengajuan dikunci sehingga dua approver
 * bersamaan menghasilkan satu keputusan final (yang kedua mendapat konflik); tiap aksi memakai kunci idempotensi;
 * setiap transisi diaudit sebagai aksi kritis (kegagalan audit membatalkan transaksi). Tidak pernah auto-approve.
 * Listener ApprovalSubmitted/ApprovalFinalized berjalan di dalam transaksi: modul domain menerapkan statusnya atomik.
 */
class ApprovalEngine
{
    use Idempotent;

    public function __construct(
        private readonly AccessEvaluator $evaluator,
        private readonly AuditLogger $audit,
        private readonly WorkflowResolver $resolver,
        private readonly SlotResolver $slots,
        private readonly ApprovalTypes $types,
    ) {}

    /**
     * Aturan inti: pembuat transaksi tidak boleh menyetujui transaksinya sendiri (PRD aturan 4, L.1 langkah 4).
     * Ditolak sebelum ada perubahan apa pun.
     *
     * @throws SelfApprovalException
     */
    public function approve(Approvable $item, User $actor): void
    {
        if ($actor->getKey() === $item->creatorId()) {
            throw SelfApprovalException::forActor($actor->getKey());
        }
    }

    /** @return ApprovalRequest|null null bila kunci idempotensi sudah dipakai */
    public function submit(Approvable&Model $subject, string $type, User $creator, string $label, string $key): ?ApprovalRequest
    {
        $result = null;

        $this->once($key, function () use ($subject, $type, $creator, $label, &$result) {
            if ($creator->getKey() !== $subject->creatorId()) {
                throw new AuthorizationException(__('apr::apr.errors.only_creator'));
            }

            if (! in_array($subject->status(), ['draft', 'returned'], true)) {
                throw ValidationException::withMessages(['subject' => __('apr::apr.errors.not_submittable')]);
            }

            if (! $this->types->has($type)) {
                throw ValidationException::withMessages(['type' => __('apr::apr.errors.unknown_type')]);
            }

            $attributes = $subject instanceof ScopedResource ? $subject->scopeAttributes() : [];
            $workflow = $this->resolver->resolve($type, $attributes, BusinessDate::now())
                ?? throw ValidationException::withMessages(['workflow' => __('apr::apr.errors.no_workflow')]);

            // Kunci baris transaksinya, baru periksa: dua pengajuan transaksi yang sama berjalan berurutan tanpa mengunci permintaan lain.
            $subject->newQueryWithoutScopes()->whereKey($subject->getKey())->lockForUpdate()->first();
            $open = ApprovalRequest::query()->where('subject_type', $subject::class)->where('subject_id', $subject->getKey())->where('status', 'in_review')->exists();
            if ($open) {
                throw ValidationException::withMessages(['subject' => __('apr::apr.errors.already_open')]);
            }

            $snapshot = $workflow->snapshot();
            $first = min(array_column($snapshot['steps'], 'position'));
            $previous = ApprovalRequest::query()->where('subject_type', $subject::class)->where('subject_id', $subject->getKey())->where('status', 'returned')->latest('id')->value('id');

            $request = ApprovalRequest::create([
                'public_id' => (string) Str::ulid(), 'transaction_type' => $type, 'subject_type' => $subject::class, 'subject_id' => $subject->getKey(),
                'subject_version' => method_exists($subject, 'approvalVersion') ? $subject->approvalVersion() : 1, 'subject_label' => mb_substr($label, 0, 120),
                'requester_id' => $subject->creatorId(), 'workflow_id' => $workflow->id, 'workflow_snapshot' => $snapshot, 'scope_attributes' => $attributes ?: null,
                'status' => 'in_review', 'lock_version' => 1, 'current_position' => $first, 'previous_request_id' => $previous, 'submitted_at' => now(),
            ]);

            $this->audit->record('approval.submitted', actor: $creator, object: $request, critical: true, version: $request->subject_version,
                metadata: ['type' => $type, 'workflow_version' => $workflow->version, 'subject' => class_basename($subject).'#'.$subject->getKey()]);

            ApprovalSubmitted::dispatch($request);
            ApprovalTaskAssigned::dispatch($request, $first);

            $result = $request;
        });

        return $result;
    }

    /**
     * @param  'approve'|'reject'|'return'  $decision
     * @return ApprovalRequest|null null bila kunci idempotensi sudah dipakai
     */
    public function decide(ApprovalRequest $request, User $actor, string $decision, ?string $reason, string $key, ?int $expectedVersion = null): ?ApprovalRequest
    {
        if (! in_array($decision, ['approve', 'reject', 'return'], true)) {
            throw ValidationException::withMessages(['decision' => __('apr::apr.errors.bad_decision')]);
        }

        if ($decision !== 'approve' && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => __('apr::apr.errors.reason_required')]);
        }

        $result = null;

        try {
            $this->once($key, function () use ($request, $actor, $decision, $reason, $expectedVersion, &$result) {
                $locked = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);
                $this->assertOpen($locked, $expectedVersion);

                if ($locked->workflow_snapshot['workflow']['separation_of_duties'] ?? true) {
                    $this->approve($locked, $actor);
                }

                [$step, $onBehalfOf, $viaFallback] = $this->slots->resolve($locked, $actor) ?? $this->deny($actor, $locked);

                if (ApprovalDecision::query()->where('request_id', $locked->id)->where('position', $locked->current_position)->where('actor_id', $actor->getKey())->exists()) {
                    throw ValidationException::withMessages(['decision' => __('apr::apr.errors.already_decided')]);
                }

                ApprovalDecision::create([
                    'request_id' => $locked->id, 'position' => $locked->current_position, 'slot' => $step['slot'], 'actor_id' => $actor->getKey(), 'on_behalf_of' => $onBehalfOf,
                    'via_fallback' => $viaFallback, 'decision' => $decision, 'reason' => $reason !== null ? trim($reason) : null, 'request_version' => $locked->subject_version, 'decided_at' => now(),
                ]);

                $this->audit->record('approval.step.decided', actor: $actor, object: $locked, critical: true, version: $locked->subject_version, metadata: [
                    'position' => $locked->current_position, 'slot' => $step['slot'], 'decision' => $decision, 'on_behalf_of' => $onBehalfOf, 'via_fallback' => $viaFallback, 'has_reason' => $reason !== null,
                ]);

                if ($viaFallback) {
                    $this->audit->record('approval.fallback.used', actor: $actor, object: $locked, critical: true, metadata: ['position' => $locked->current_position, 'permission' => $step['permission']]);
                }

                if ($decision !== 'approve') {
                    $this->finalize($locked, $decision === 'reject' ? 'rejected' : 'returned', $actor);
                } else {
                    $this->advance($locked, $actor);
                }

                $result = $locked->fresh();
            });
        } catch (AuthorizationException $e) {
            // Dicatat DI LUAR transaksi yang dibatalkan, agar jejak penolakan tidak ikut rollback.
            $this->audit->record('access.denied', actor: $actor, object: [ApprovalRequest::class, $request->id], result: 'denied', metadata: ['permission' => 'approval.step', 'reason' => 'not_approver']);

            throw $e;
        }

        return $result;
    }

    /** @return ApprovalRequest|null null bila kunci idempotensi sudah dipakai */
    public function cancel(ApprovalRequest $request, User $actor, string $reason, string $key): ?ApprovalRequest
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('apr::apr.errors.reason_required')]);
        }

        $result = null;

        try {
            $this->once($key, function () use ($request, $actor, $reason, &$result) {
                $locked = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);
                $this->assertOpen($locked, null);

                $allowed = $actor->getKey() === $locked->requester_id
                    || $this->evaluator->simulate($actor, 'APR.cancel', new SimulatedResource($locked->scopeAttributes(), $locked->requester_id, 'in_review'))->allowed;

                if (! $allowed) {
                    throw new AuthorizationException(__('apr::apr.errors.cannot_cancel'));
                }

                ApprovalDecision::create([
                    'request_id' => $locked->id, 'position' => $locked->current_position, 'slot' => 0, 'actor_id' => $actor->getKey(), 'decision' => 'cancel',
                    'reason' => trim($reason), 'request_version' => $locked->subject_version, 'decided_at' => now(),
                ]);

                $this->finalize($locked, 'cancelled', $actor);
                $result = $locked->fresh();
            });
        } catch (AuthorizationException $e) {
            $this->audit->record('access.denied', actor: $actor, object: [ApprovalRequest::class, $request->id], result: 'denied', metadata: ['permission' => 'APR.cancel', 'reason' => 'not_requester_or_authorised']);

            throw $e;
        }

        return $result;
    }

    private function assertOpen(ApprovalRequest $locked, ?int $expectedVersion): void
    {
        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['request' => __('apr::apr.errors.already_final')]);
        }

        if ($expectedVersion !== null && $locked->lock_version !== $expectedVersion) {
            throw ValidationException::withMessages(['request' => __('apr::apr.errors.stale')]);
        }
    }

    private function deny(User $actor, ApprovalRequest $request): never
    {
        throw new AuthorizationException(__('apr::apr.errors.not_approver'));
    }

    /** Semua slot posisi ini terisi -> posisi berikutnya, atau final approved. */
    private function advance(ApprovalRequest $locked, User $actor): void
    {
        $filled = ApprovalDecision::query()->where('request_id', $locked->id)->where('position', $locked->current_position)->where('decision', 'approve')->count();

        if ($filled < count($locked->stepsAt($locked->current_position))) {
            $locked->update(['lock_version' => $locked->lock_version + 1]);

            return;
        }

        $next = collect($locked->positions())->filter(fn ($p) => $p > $locked->current_position)->min();

        if ($next === null) {
            $this->finalize($locked, 'approved', $actor);

            return;
        }

        $locked->update(['current_position' => $next, 'lock_version' => $locked->lock_version + 1]);
        ApprovalTaskAssigned::dispatch($locked, $next);
    }

    private function finalize(ApprovalRequest $locked, string $outcome, User $actor): void
    {
        $locked->update(['status' => $outcome, 'decided_at' => now(), 'finalized_by' => $actor->getKey(), 'lock_version' => $locked->lock_version + 1]);

        $this->audit->record("approval.{$outcome}", actor: $actor, object: $locked, critical: true, version: $locked->subject_version, metadata: ['type' => $locked->transaction_type]);

        ApprovalFinalized::dispatch($locked->fresh(), $outcome);
    }
}
