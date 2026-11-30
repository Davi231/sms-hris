<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\KpiReader;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Modules\Performance\ReviewRevisions;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concerns\LockRows;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** WF-PER Draft: penilaian dibuat dari hasil KPI berstatus Final (BR-PER), satu atau banyak sekaligus; semuanya atau tidak sama sekali. */
class CreateReviews
{
    use Idempotent;

    public function __construct(private readonly ReviewAccess $access, private readonly KpiReader $kpi, private readonly AuditLogger $audit) {}

    public const MAX = 200; // pagar teknis

    /**
     * @param  array{assessment_ids?: mixed}  $data
     * @return PerformanceReview|null penilaian pertama yang dibuat; null bila kunci idempotensi sudah dipakai
     */
    public function handle(User $actor, array $data, string $idempotencyKey): ?PerformanceReview
    {
        Gate::forUser($actor)->authorize('PER.assign');

        $result = null;

        $this->once('per.create.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $ids = collect(is_array($data['assessment_ids'] ?? null) ? $data['assessment_ids'] : [])->map(fn ($id) => (int) $id)->unique()->values();

            if ($ids->isEmpty() || $ids->count() > self::MAX) {
                PerRules::fail('assessment_ids', 'choose', ['max' => self::MAX]);
            }

            // Karyawan dikunci lebih dulu: pembukaan ulang atau finalisasi KPI mereka menunggu.
            LockRows::byKey(Employee::query()->whereIn('id', KpiAssessment::query()->whereKey($ids)->select('employee_id')));
            $assessments = KpiAssessment::query()->whereKey($ids)->with('employee')->orderBy('id')->get();

            if ($assessments->count() !== $ids->count()) {
                abort(404);
            }

            foreach ($assessments as $assessment) {
                $subject = new PerformanceReview(['employee_id' => $assessment->employee_id, 'project_id' => $assessment->project_id, 'site_id' => $assessment->site_id]);
                $subject->setRelation('employee', $assessment->employee);
                Gate::forUser($actor)->authorize('PER.assign', $subject);
                $this->access->refuseOwn($actor, $assessment->employee);
                $kpi = $this->kpi->current($assessment->id) ?? PerRules::fail('assessment_ids', 'kpi_not_final', ['names' => $assessment->employee->full_name]);

                if (PerformanceReview::query()->where('employee_id', $assessment->employee_id)->where('period', $assessment->period)->exists()) {
                    PerRules::fail('assessment_ids', 'already_exists', ['names' => $assessment->employee->full_name]);
                }

                try {
                    $review = PerformanceReview::create(['employee_id' => $assessment->employee_id, 'kpi_assessment_id' => $assessment->id, 'assignment_id' => $assessment->assignment_id,
                        'project_id' => $assessment->project_id, 'site_id' => $assessment->site_id, 'period' => $assessment->period, 'period_start' => $assessment->period_start,
                        'status' => 'draft', 'revision' => 1, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
                } catch (UniqueConstraintViolationException) {
                    PerRules::fail('assessment_ids', 'already_exists', ['names' => $assessment->employee->full_name]);
                }

                $review->versions()->create(ReviewRevisions::snapshot($kpi) + ['revision' => 1, 'status' => 'draft', 'contributors' => [$actor->getKey()]]);
                $this->audit->record('performance.review.created', actor: $actor, object: $review, critical: true, version: 1,
                    metadata: ['employee_id' => $review->employee_id, 'period' => $review->period, 'kpi_revision' => $kpi['revision']]);
                $result ??= $review->fresh();
            }
        });

        return $result;
    }
}
