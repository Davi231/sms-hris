<?php

namespace App\Modules\Performance;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\KpiReader;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\PrivateNote;
use App\Modules\Performance\Models\ReviewVersion;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Aturan akses PER (TODO-DEC-08). Urutan kunci: karyawan (induk) dulu, baru penilaian. Tidak ada yang mengelola penilaiannya sendiri.
 * Catatan privat dan bukti: hanya penulisnya dan pemegang PER.approve atas penilaian itu.
 */
class ReviewAccess
{
    public function __construct(private readonly KpiReader $kpi) {}

    /** @param list<string> $statuses */
    public function lock(User $actor, PerformanceReview $review, array $statuses): PerformanceReview
    {
        $this->refuseOwn($actor, Employee::query()->lockForUpdate()->findOrFail($review->employee_id));
        $locked = PerformanceReview::query()->lockForUpdate()->findOrFail($review->id);

        if (! in_array($locked->getAttribute('status'), $statuses, true)) {
            PerRules::fail('review', 'not_editable');
        }

        return $locked;
    }

    public function refuseOwn(User $actor, Employee $employee): void
    {
        if ($employee->user_id !== null && $employee->user_id === $actor->getKey()) {
            PerRules::fail('review', 'own');
        }
    }

    /** Salinan KPI revisi ini tertinggal: KPI direvisi sesudahnya, atau sedang dibuka lagi. */
    public function kpiStale(PerformanceReview $review, ReviewVersion $version): bool
    {
        $current = $this->kpi->current($review->kpi_assessment_id);

        return $current === null || $current['result_id'] !== $version->kpi_result_id;
    }

    /** Memegang PER.approve atas penilaian ini (izin + scope), apa pun statusnya: untuk hak baca catatan privat dan bukti. */
    public function approves(User $actor, PerformanceReview $review): bool
    {
        return Gate::forUser($actor)->allows('PER.approve', new SimulatedResource($review->scopeAttributes()));
    }

    /** @return Collection<int, PrivateNote> catatan privat berisi yang boleh dibaca pelaku */
    public function visibleNotes(User $actor, PerformanceReview $review, ReviewVersion $version): Collection
    {
        $approver = $this->approves($actor, $review);

        return $version->privateNotes()->whereNotNull('note')->get()->filter(fn (PrivateNote $n) => $approver || $n->author_id === $actor->getKey())->values();
    }

    public function seesEvidence(User $actor, PerformanceReview $review, ReviewVersion $version): bool
    {
        return $version->evidence_path !== null && ($version->evidence_by === $actor->getKey() || $this->approves($actor, $review));
    }

    /** UX-14: sidik penilaian beserta revisi berjalan dan catatan privatnya. */
    public function version(PerformanceReview $review): string
    {
        $row = $review->withoutRelations();
        $current = $row->current();

        return RecordVersion::of($row, $current, $current->privateNotes()->get());
    }

    public function assertVersion(?string $expected, PerformanceReview $review): void
    {
        $row = $review->withoutRelations();
        $current = $row->current();
        RecordVersion::assert($expected, $row, $current, $current->privateNotes()->get());
    }
}
