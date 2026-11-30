<?php

namespace App\Modules\Client\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientCloseRequest;
use App\Modules\Client\Models\ClientStatusChange;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/** Menerapkan hasil approval override penutupan, di dalam transaksi keputusan. Saat disetujui, klien harus masih Active; kalau tidak, keputusan dibatalkan. */
class ApplyClientOutcome
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->request($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $close = $this->request($event->request);

        if ($close === null) {
            return;
        }

        if ($event->outcome !== 'approved') {
            $close->update(['status' => $event->outcome]);

            return;
        }

        $client = Client::query()->lockForUpdate()->findOrFail($close->client_id);

        if ($client->status !== 'active') {
            throw ValidationException::withMessages(['client' => __('cli::cli.errors.not_active_to_close')]);
        }

        $client->update(['status' => 'inactive', 'deactivated_at' => now()]);
        ClientStatusChange::create(['client_id' => $client->id, 'from_status' => 'active', 'to_status' => 'inactive', 'reason' => $close->reason, 'via' => 'override',
            'actor_id' => $event->request->finalized_by, 'close_request_id' => $close->id]);
        $close->update(['status' => 'approved', 'approved_by' => $event->request->finalized_by, 'approved_at' => now()]);
        $this->audit->record('client.deactivated', actor: $event->request->finalized_by, object: $client, critical: true, metadata: ['via' => 'override', 'request' => $close->id, 'projects' => count($close->projects_snapshot ?? [])]);
    }

    private function request(ApprovalRequest $request): ?ClientCloseRequest
    {
        return $request->subject_type === ClientCloseRequest::class ? ClientCloseRequest::query()->lockForUpdate()->find($request->subject_id) : null;
    }
}
