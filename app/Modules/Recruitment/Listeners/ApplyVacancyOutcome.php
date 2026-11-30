<?php

namespace App\Modules\Recruitment\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyAccess;
use App\Modules\Recruitment\VacancyData;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;

/** Persetujuan menerbitkan lowongan, di dalam transaksi keputusan; permintaan tenaga dan sisa jumlahnya diperiksa ulang. */
class ApplyVacancyOutcome
{
    public function __construct(private readonly VacancyAccess $access, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->vacancy($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $vacancy = $this->vacancy($event->request);

        if ($vacancy === null) {
            return;
        }

        if ($event->outcome === 'approved') {
            $request = $vacancy->manpowerRequest;

            if ($request->getAttribute('status') !== 'approved' || $vacancy->quantity > $this->access->remaining($request, $vacancy->id)) {
                VacancyData::fail('vacancy', 'request_changed');
            }

            if ($vacancy->closes_on->toDateString() < BusinessDate::today()) {
                VacancyData::fail('vacancy', 'closing_passed');
            }
        }

        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $status = ['approved' => 'published', 'rejected' => 'rejected'][$event->outcome] ?? 'returned';
        $vacancy->update(['status' => $status, 'decision_note' => $note === null ? null : mb_substr($note, 0, 500)] + ($status === 'published' ? ['published_at' => now()] : []));
        $this->audit->record('recruitment.vacancy.'.$status, actor: $event->request->finalized_by, object: $vacancy, critical: true, metadata: ['note' => $note]);
    }

    private function vacancy(ApprovalRequest $approval): ?Vacancy
    {
        if ($approval->subject_type !== Vacancy::class) {
            return null;
        }

        $requestId = Vacancy::query()->whereKey($approval->subject_id)->value('manpower_request_id');

        if ($requestId === null) {
            return null;
        }

        $this->access->lockRequest((int) $requestId);

        return Vacancy::query()->lockForUpdate()->find($approval->subject_id);
    }
}
