<?php

namespace App\Modules\Project\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Client\ClientGate;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\ProjectRules;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan hasil approval pada proyek dan kuota, di dalam transaksi keputusan. Saat DISETUJUI, aturan diperiksa ULANG (klien masih Active, periode belum lewat,
 * kuota tidak bentrok) dan keputusan dibatalkan bila gagal.
 */
class ApplyProjectOutcome
{
    public const SUBJECTS = [Project::class, ProjectQuota::class];

    public function __construct(private readonly ProjectRules $rules, private readonly ClientGate $clients, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->subject($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $subject = $this->subject($event->request);

        if ($subject === null) {
            return;
        }

        if ($event->outcome !== 'approved') {
            $subject->update(['status' => $event->outcome]);

            return;
        }

        if ($subject instanceof Project) {
            $this->rules->assertProject($subject, checkClient: false);
            $this->clients->assertCanReceiveProjects($subject->client_id);

            if ($subject->end_date->toDateString() < BusinessDate::today()) {
                throw ValidationException::withMessages(['end_date' => __('pro::pro.errors.date_past')]);
            }

            $subject->update(['status' => 'active', 'approved_by' => $event->request->finalized_by, 'approved_at' => now(), 'activated_at' => now()]);
            ProjectChange::create(['project_id' => $subject->id, 'kind' => 'status', 'summary' => ['from' => 'in_review', 'to' => 'active'], 'actor_id' => $event->request->finalized_by]);
            $this->audit->record('project.activated', actor: $event->request->finalized_by, object: $subject, critical: true);

            return;
        }

        $this->rules->assertQuota($subject, ['active']);
        $subject->update(['status' => 'active', 'approved_by' => $event->request->finalized_by, 'approved_at' => now()]);
        ProjectChange::create(['project_id' => $subject->project_id, 'kind' => 'quota', 'summary' => ['position_id' => $subject->position_id, 'site_id' => $subject->site_id, 'quota' => $subject->quota, 'effective_from' => $subject->effective_from->toDateString()], 'actor_id' => $event->request->finalized_by]);
    }

    private function subject(ApprovalRequest $request): ?Model
    {
        if (! in_array($request->subject_type, self::SUBJECTS, true)) {
            return null;
        }

        // Induk dulu, searah dengan simpan kuota: riwayat yang ditulis di sini merujuk proyek (kunci asing), terbalik berarti deadlock.
        if ($request->subject_type === ProjectQuota::class) {
            Project::query()->whereIn('id', ProjectQuota::query()->whereKey($request->subject_id)->select('project_id'))->lockForUpdate()->get();
        }

        return $request->subject_type::query()->lockForUpdate()->find($request->subject_id);
    }
}
