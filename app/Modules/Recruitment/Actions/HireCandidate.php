<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Employee\EmployeeIntake;
use App\Modules\Employee\Models\Employee;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Events\CandidateHired;
use App\Modules\Recruitment\Models\Candidacy;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** ATS-005 / UAT-ATS: kandidat dengan penawaran diterima menjadi employee draf SEKALI; pengulangan mengembalikan employee yang sama. Dibatasi kuota lowongan. */
class HireCandidate
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly EmployeeIntake $intake, private readonly AuditLogger $audit) {}

    /** @param array{join_date?: mixed, existing_number?: mixed} $data  unit mengikuti pemilik jabatan lowongan */
    public function handle(User $actor, Application $application, array $data, string $idempotencyKey): ?Employee
    {
        Gate::forUser($actor)->authorize('ATS.approve', $application);

        $result = null;

        $this->once('ats.hire.'.$idempotencyKey, function () use ($actor, $application, $data, &$result) {
            $candidacy = $this->candidacies->lock($application, false);

            if ($candidacy->hired_employee_id !== null) {
                $result = $candidacy->employee;

                return;
            }

            if ($candidacy->outcome !== null) {
                Candidacies::fail('candidate', 'finished');
            }

            $offer = $candidacy->offers()->where('status', 'accepted')->first() ?? Candidacies::fail('candidate', 'offer_required');
            $vacancy = $candidacy->vacancy;

            if (Candidacy::query()->where('vacancy_id', $vacancy->id)->where('outcome', 'hired')->count() >= $vacancy->quantity) {
                Candidacies::fail('candidate', 'quota_full');
            }

            if ($vacancy->manpowerRequest->getAttribute('status') !== 'approved') {
                Candidacies::fail('candidate', 'request_changed');
            }

            $join = ShiftRules::date(($data['join_date'] ?? null) ?: $offer->start_date->toDateString(), 'join_date');
            $number = strtoupper(trim((string) ($data['existing_number'] ?? '')));
            $snapshot = $application->snapshot;

            if ($number !== '') {
                $employee = Employee::query()->where('employee_number', $number)->lockForUpdate()->first() ?? Candidacies::fail('existing_number', 'employee_missing');
            } else {
                $same = $this->intake->findSamePerson($snapshot['email'], $snapshot['phone']);

                if ($same !== null) {
                    Candidacies::fail('existing_number', 'duplicate_person', ['number' => $same->employee_number]);
                }

                $employee = $this->intake->createDraft($actor, ['full_name' => $snapshot['name'], 'personal_email' => $snapshot['email'], 'phone' => $snapshot['phone'], 'join_date' => $join],
                    $this->intake->unitOfPosition($vacancy->position_id, Carbon::parse($join)), $vacancy->position_id, Carbon::parse($join));
            }

            $candidacy->update(['outcome' => 'hired', 'hired_employee_id' => $employee->id, 'hired_at' => now()]);
            $this->candidacies->record($candidacy, $actor, 'hired', $employee->employee_number);
            $this->progress->set($application, 'completed');
            $this->audit->record('recruitment.candidate.hired', actor: $actor, object: $candidacy, critical: true, metadata: ['employee_id' => $employee->id]);
            CandidateHired::dispatch($application->id, $employee->id, $vacancy->project->service_type_id, $join, $actor->getKey());
            $result = $employee;
        });

        return $result;
    }
}
