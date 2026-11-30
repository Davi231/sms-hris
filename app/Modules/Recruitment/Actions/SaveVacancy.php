<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyAccess;
use App\Modules\Recruitment\VacancyData;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** ATS-001: draf lowongan dari permintaan tenaga yang disetujui; jumlahnya tidak melebihi sisa permintaan. */
class SaveVacancy
{
    use Idempotent;

    public function __construct(private readonly VacancyAccess $access, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  manpower_request_id hanya dipakai saat membuat */
    public function handle(User $actor, ?Vacancy $vacancy, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Vacancy
    {
        if ($vacancy === null) {
            Gate::forUser($actor)->authorize('ATS.create');
            $source = ManpowerRequest::query()->findOrFail((int) ($data['manpower_request_id'] ?? 0));
            Gate::forUser($actor)->authorize('ATS.create', $this->access->request($source));
        } else {
            Gate::forUser($actor)->authorize('ATS.update', $vacancy);
        }

        $result = null;

        $this->once('ats.save.'.$idempotencyKey, function () use ($actor, $vacancy, $data, $expectedVersion, &$result) {
            if ($vacancy === null) {
                $request = $this->access->lockRequest((int) $data['manpower_request_id']);
                $row = null;
            } else {
                [$request, $row] = $this->access->lock($vacancy, Vacancy::EDITABLE);
                RecordVersion::assert($expectedVersion, $row);
            }

            if ($request->getAttribute('status') !== 'approved') {
                VacancyData::fail('manpower_request_id', 'request_not_approved');
            }

            $values = VacancyData::attributes($data, $this->access->remaining($request, $row?->id)) + ['last_edited_by' => $actor->getKey()];

            if ($row === null) {
                $row = Vacancy::create($values + ['manpower_request_id' => $request->id, 'project_id' => $request->project_id, 'site_id' => $request->site_id, 'position_id' => $request->position_id,
                    'status' => 'draft', 'created_by' => $actor->getKey()]);
            } else {
                $row->update($values);
            }

            $this->audit->record('recruitment.vacancy.saved', actor: $actor, object: $row, metadata: ['request' => $request->id, 'quantity' => $row->quantity, 'closes_on' => $row->closes_on->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }
}
