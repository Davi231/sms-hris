<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyData;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** Setujui (terbit), kembalikan, atau tolak; lewat mesin persetujuan (tanpa self-approval; idempotensi di mesin). */
class DecideVacancy
{
    public function __construct(private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, Vacancy $vacancy, string $decision, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?Vacancy
    {
        Gate::forUser($actor)->authorize('ATS.approve', $vacancy);
        $fresh = $vacancy->fresh();
        RecordVersion::assert($expectedVersion, $fresh);
        $approval = ApprovalRequest::query()->where('subject_type', Vacancy::class)->where('subject_id', $fresh->id)->where('status', 'in_review')->latest('id')->first()
            ?? VacancyData::fail('vacancy', 'not_in_review');

        return $this->engine->decide($approval, $actor, $decision, $note, 'ats.decide.'.$idempotencyKey) === null ? null : $fresh->fresh();
    }
}
