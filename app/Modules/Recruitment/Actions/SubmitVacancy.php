<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyAccess;
use App\Modules\Recruitment\VacancyData;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** Ajukan lowongan untuk disahkan; terbit bila disetujui orang lain. */
class SubmitVacancy
{
    use Idempotent;

    public function __construct(private readonly VacancyAccess $access, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Vacancy $vacancy, string $idempotencyKey, ?string $expectedVersion = null): ?Vacancy
    {
        Gate::forUser($actor)->authorize('ATS.submit', $vacancy);

        $result = null;

        $this->once('ats.submit.'.$idempotencyKey, function () use ($actor, $vacancy, $idempotencyKey, $expectedVersion, &$result) {
            [$request, $row] = $this->access->lock($vacancy, Vacancy::EDITABLE);
            RecordVersion::assert($expectedVersion, $row);

            if ($request->getAttribute('status') !== 'approved' || $row->quantity > $this->access->remaining($request, $row->id)) {
                VacancyData::fail('vacancy', 'request_changed');
            }

            if ($row->closes_on->toDateString() < BusinessDate::today()) {
                VacancyData::fail('vacancy', 'closing_passed');
            }

            $row->update(['last_edited_by' => $actor->getKey()]);
            $this->engine->submit($row, 'ats.vacancy', $actor, $row->number().' · '.mb_substr($row->title, 0, 80), 'ats.engine.'.$idempotencyKey);
            $this->audit->record('recruitment.vacancy.submitted', actor: $actor, object: $row, critical: true);

            $result = $row->fresh();
        });

        return $result;
    }
}
