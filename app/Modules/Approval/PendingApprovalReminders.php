<?php

namespace App\Modules\Approval;

use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Notification\ReminderSource;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Carbon;

/** Sumber pengingat NTF-003: pengajuan yang menunggu di satu posisi; dihitung per posisi supaya langkah berikutnya mulai dari awal. */
class PendingApprovalReminders implements ReminderSource
{
    public function __construct(private readonly ApproverDirectory $directory) {}

    public function key(): string
    {
        return 'approval.pending';
    }

    public function candidates(): iterable
    {
        foreach (ApprovalRequest::query()->where('status', 'in_review')->get() as $request) {
            $filled = ApprovalDecision::query()->where('request_id', $request->id)->where('position', $request->current_position)->where('decision', 'approve')->pluck('slot')->all();
            $lastActivity = ApprovalDecision::query()->where('request_id', $request->id)->max('decided_at');
            $since = Carbon::parse($lastActivity ?? $request->submitted_at);
            $object = new SimulatedResource($request->scopeAttributes(), $request->requester_id, 'in_review');

            foreach ($request->stepsAt($request->current_position) as $step) {
                if (in_array($step['slot'], $filled, true)) {
                    continue;
                }

                foreach ($this->directory->eligible($step['permission'], $object) as $approver) {
                    yield [
                        'subject_type' => 'approval_request:'.$request->current_position, 'subject_id' => $request->id, 'recipient' => $approver, 'since' => $since,
                        'params' => ['type' => $request->transaction_type, 'request' => $request->public_id], 'link' => ['route' => 'approvals.show', 'params' => [$request->public_id]],
                    ];
                }
            }
        }
    }
}
