<?php

namespace App\Modules\Manpower\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Audit\AuditLogger;

/** Menerapkan hasil approval di dalam transaksi keputusan. Saat DISETUJUI, aturan diperiksa ulang (kekurangan bisa berubah) dan keputusan dibatalkan bila gagal. */
class ApplyManpowerOutcome
{
    public function __construct(private readonly ManpowerRules $rules, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->apply($event->request, 'in_review', null);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $this->apply($event->request, $event->outcome, $event->request->finalized_by);
    }

    private function apply(ApprovalRequest $approval, string $status, ?int $decider): void
    {
        if ($approval->subject_type !== ManpowerRequest::class) {
            return;
        }

        $request = ManpowerRequest::query()->lockForUpdate()->find($approval->subject_id);

        if ($request === null) {
            return;
        }

        $from = $request->getAttribute('status');

        if ($status === 'approved') {
            $this->rules->assert($request, null);
            $request->fill(['approved_by' => $decider, 'approved_at' => now()]);
        }

        $request->fill(['status' => $status])->save();
        ManpowerChange::create(['request_id' => $request->id, 'kind' => 'status', 'summary' => ['from' => $from, 'to' => $status], 'actor_id' => $decider ?? $approval->requester_id]);

        if ($status === 'approved') {
            $this->audit->record('manpower.approved', actor: $decider, object: $request, critical: true, version: $request->version);
        }
    }
}
