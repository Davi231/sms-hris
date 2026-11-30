<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyAccess;
use App\Modules\Recruitment\VacancyData;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/** Menutup lowongan terbit (tidak menerima lamaran lagi) atau membatalkan draf, selalu dengan alasan. Baris tetap ada. */
class CloseVacancy
{
    use Idempotent;

    public function __construct(private readonly VacancyAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Vacancy $vacancy, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?Vacancy
    {
        $this->authorize($actor, $vacancy);

        $result = null;

        $this->once('ats.close.'.$idempotencyKey, function () use ($actor, $vacancy, $reason, $expectedVersion, &$result) {
            [, $row] = $this->access->lock($vacancy, ['published', ...Vacancy::EDITABLE]);
            RecordVersion::assert($expectedVersion, $row);
            $reason = trim((string) $reason);

            if ($reason === '') {
                VacancyData::fail('reason', 'reason');
            }

            $status = $row->getAttribute('status') === 'published' ? 'closed' : 'cancelled';
            $row->update(['status' => $status, 'closed_reason' => mb_substr($reason, 0, 500), 'closed_by' => $actor->getKey(), 'closed_at' => now()]);
            $this->audit->record('recruitment.vacancy.'.$status, actor: $actor, object: $row, critical: true, metadata: ['reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }

    /** ATS.update atau ATS.approve atas lowongan itu. Izin approve diperiksa terhadap scope saja (statusnya bukan "menunggu keputusan"). */
    public function authorize(User $actor, Vacancy $vacancy): void
    {
        $gate = Gate::forUser($actor);

        if (! $gate->allows('ATS.update', $vacancy) && ! $gate->allows('ATS.approve', new SimulatedResource($vacancy->scopeAttributes()))) {
            $gate->authorize('ATS.update', $vacancy); // menghasilkan 403 atau 404 yang sesuai

            throw new AuthorizationException;
        }
    }
}
