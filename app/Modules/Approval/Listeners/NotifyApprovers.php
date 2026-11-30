<?php

namespace App\Modules\Approval\Listeners;

use App\Modules\Approval\ApproverDirectory;
use App\Modules\Approval\Events\ApprovalTaskAssigned;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Notification\Notifier;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;

/**
 * Tugas baru di sebuah posisi: pemberitahuan ke approver yang berhak (dan delegasinya); bila tidak ada approver aktif,
 * ke pemegang fallback resmi. Isi hanya jenis, nama pemohon, nama tahap, dan ID pengajuan (tanpa nominal/dokumen).
 */
class NotifyApprovers
{
    public function __construct(private readonly ApproverDirectory $directory, private readonly Notifier $notifier) {}

    public function handle(ApprovalTaskAssigned $event): void
    {
        $request = $event->request;
        $object = new SimulatedResource($request->scopeAttributes(), $request->requester_id, 'in_review');
        $recipients = collect();
        $names = [];

        foreach ($request->stepsAt($event->position) as $step) {
            $names[] = $step['name'];
            $eligible = $this->directory->eligible($step['permission'], $object);

            if ($eligible->isEmpty()) {
                $recipients = $recipients->merge($this->directory->eligible($step['fallback_permission'], $object));

                continue;
            }

            $recipients = $recipients->merge($eligible);

            $delegates = ApprovalDelegation::query()->where('status', 'active')->effectiveOn(BusinessDate::now())->whereIn('delegator_id', $eligible->pluck('id'))->get()
                ->filter(fn ($d) => in_array($request->transaction_type, $d->transaction_types ?? [], true))->pluck('delegate_id');
            $recipients = $recipients->merge($delegates);
        }

        $recipients = $recipients->map(fn ($r) => is_object($r) ? $r->id : (int) $r)->reject(fn ($id) => $id === $request->requester_id)->unique()->values();

        $this->notifier->notify('approval.task.assigned', $recipients, [
            'type' => $request->transaction_type, 'requester' => $request->requester?->name ?? '', 'step' => implode(', ', array_unique($names)), 'request' => $request->public_id,
        ], ['route' => 'approvals.show', 'params' => [$request->public_id]], "task:{$request->public_id}:{$event->position}");
    }
}
