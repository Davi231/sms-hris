<?php

namespace App\Modules\Organization\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Organization\OrgGraph;
use App\Modules\Organization\OrgRules;
use Illuminate\Database\Eloquent\Model;

/**
 * Menerapkan hasil approval pada perubahan organisasi, di dalam transaksi keputusan. Saat DISETUJUI, aturan (siklus, bentrok, rujukan, tanggal)
 * diperiksa ULANG terhadap versi yang sudah aktif: pengajuan yang saling bertentangan tidak bisa lolos bersamaan, dan keputusan dibatalkan.
 */
class ApplyOrgOutcome
{
    public const SUBJECTS = [OrgUnitVersion::class, OrgPositionVersion::class, OrgSupervisorLink::class];

    public function __construct(private readonly OrgRules $rules) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        if ($subject = $this->subject($event->request)) {
            $subject->update(['status' => 'in_review']);
        }
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $subject = $this->subject($event->request);

        if ($subject === null) {
            return;
        }

        if ($event->outcome === 'approved') {
            $this->rules->assertChange($subject, OrgGraph::LIVE);
            $subject->update(['status' => 'active', 'approved_by' => $event->request->finalized_by, 'approved_at' => now()]);

            return;
        }

        $subject->update(['status' => $event->outcome]); // rejected | returned | cancelled
    }

    private function subject(ApprovalRequest $request): ?Model
    {
        return in_array($request->subject_type, self::SUBJECTS, true) ? $request->subject_type::query()->lockForUpdate()->find($request->subject_id) : null;
    }
}
