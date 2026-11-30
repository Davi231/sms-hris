<?php

namespace App\Modules\Performance\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Modules\Performance\ReviewRevisions;
use App\Support\Audit\AuditLogger;

/**
 * WF-PER Reviewed -> Approved, di dalam transaksi keputusan. Penyusun dan yang dinilai tidak menyetujui; salinan KPI harus masih yang berlaku.
 * Dikembalikan (juga ditolak atau dibatalkan dari kotak persetujuan) membuat revisi baru untuk reviewer; revisi lama terkunci.
 */
class ApplyReviewOutcome
{
    public function __construct(private readonly ReviewAccess $access, private readonly ReviewRevisions $revisions, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $review = $this->review($event->request);

        if ($review === null) {
            return;
        }

        $review->current()->update(['status' => 'reviewed']);
        $review->update(['status' => 'reviewed']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $review = $this->review($event->request);

        if ($review === null) {
            return;
        }

        $version = $review->current();
        $decider = (int) $event->request->finalized_by;
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $note = $note === null ? null : mb_substr($note, 0, 500);
        $decision = ['decided_by' => $decider, 'decided_at' => now(), 'decision_note' => $note];

        if ($event->outcome === 'approved') {
            if ($review->employee->user_id !== null && $review->employee->user_id === $decider) {
                PerRules::fail('review', 'own');
            }

            if (in_array($decider, $version->contributors ?? [], true)) {
                PerRules::fail('review', 'author');
            }

            if ($this->access->kpiStale($review, $version)) {
                PerRules::fail('review', 'kpi_changed');
            }

            $version->update(['status' => 'approved'] + $decision);
            $review->update(['status' => 'approved']);
        } else {
            $version->update(['status' => 'returned', 'locked_at' => now()] + $decision);
            // Penyetuju bukan penyusun: daftar penyusun revisi berikutnya tidak ditambah.
            $next = $this->revisions->next($review, $version, (int) $version->reviewed_by, 'returned', ['decision_note' => $note]);
            $review->update(['status' => 'returned', 'revision' => $next->revision]);
        }

        $this->audit->record('performance.review.'.($event->outcome === 'approved' ? 'approved' : 'returned'), actor: $decider, object: $review, critical: true, version: $version->revision,
            metadata: ['outcome' => $event->outcome, 'note' => $note]);
    }

    /** Urutan kunci sama dengan aksi lain: baris karyawan (induk) dulu, baru penilaian. */
    private function review(ApprovalRequest $approval): ?PerformanceReview
    {
        if ($approval->subject_type !== PerformanceReview::class) {
            return null;
        }

        Employee::query()->whereIn('id', PerformanceReview::query()->whereKey($approval->subject_id)->select('employee_id'))->lockForUpdate()->get();

        return PerformanceReview::query()->lockForUpdate()->find($approval->subject_id);
    }
}
