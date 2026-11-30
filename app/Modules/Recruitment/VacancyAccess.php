<?php

namespace App\Modules\Recruitment;

use App\Models\User;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Sasaran izin, batas daftar, dan urutan kunci ATS: permintaan tenaga (induk) dulu, baru lowongan. */
class VacancyAccess
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** Lowongan belum ada: scope diambil dari permintaan tenaganya. */
    public function request(ManpowerRequest $request): ScopedResource
    {
        return new SimulatedResource((new Vacancy(['project_id' => $request->project_id, 'site_id' => $request->site_id]))->scopeAttributes());
    }

    /** @param list<string> $permissions */
    public function vacancies(User $user, array $permissions): Builder
    {
        $refs = $this->refs($user, $permissions);

        return Vacancy::query()->when($refs !== null, fn (Builder $query) => $query->where(function (Builder $q) use ($refs) {
            $q->whereRaw('1 = 0')->orWhereIn('project_id', $refs['project'])->orWhereIn('site_id', $refs['site'])
                ->orWhereIn('site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id'))->orWhereIn('id', $refs['vacancy']);
        }));
    }

    /** @param list<string> $permissions */
    public function requests(User $user, array $permissions): Builder
    {
        $refs = $this->refs($user, $permissions);

        return ManpowerRequest::query()->where('status', 'approved')->when($refs !== null, fn (Builder $query) => $query->where(function (Builder $q) use ($refs) {
            $q->whereRaw('1 = 0')->orWhereIn('project_id', $refs['project'])->orWhereIn('site_id', $refs['site'])->orWhereIn('site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id'));
        }));
    }

    /** Jumlah pada permintaan yang belum dipakai lowongan aktif lain (lowongan terbit yang sudah lewat tanggal tutup tidak memesan). */
    public function remaining(ManpowerRequest $request, ?int $exceptVacancy = null): int
    {
        $used = Vacancy::query()->where('manpower_request_id', $request->id)->whereIn('status', Vacancy::ACTIVE)->when($exceptVacancy, fn ($q) => $q->where('id', '!=', $exceptVacancy))->get()
            ->reject(fn (Vacancy $v) => $v->expired())->sum('quantity');

        return max(0, $request->quantity - $used);
    }

    public function lockRequest(int $id): ManpowerRequest
    {
        return ManpowerRequest::query()->lockForUpdate()->findOrFail($id);
    }

    /** @param list<string> $statuses @return array{0: ManpowerRequest, 1: Vacancy} */
    public function lock(Vacancy $vacancy, array $statuses): array
    {
        $request = $this->lockRequest($vacancy->manpower_request_id);
        $locked = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->id);

        if (! in_array($locked->getAttribute('status'), $statuses, true)) {
            throw ValidationException::withMessages(['vacancy' => __('ats::ats.errors.not_editable')]);
        }

        return [$request, $locked];
    }

    /** @param list<string> $permissions @return array{project: list<int>, site: list<int>, region: list<int>, vacancy: list<int>}|null null = seluruh perusahaan */
    private function refs(User $user, array $permissions): ?array
    {
        $refs = ['project' => [], 'site' => [], 'region' => [], 'vacancy' => []];

        foreach ($permissions as $permission) {
            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                foreach ($grant->scopes as $scope) {
                    if ($scope['type'] === ScopeType::Company) {
                        return null;
                    }

                    $key = $scope['type'] === ScopeType::Resource ? ($scope['resource_type'] ?? '') : $scope['type']->value;

                    if ($scope['ref'] !== null && array_key_exists($key, $refs)) {
                        $refs[$key][] = $scope['ref'];
                    }
                }
            }
        }

        return $refs;
    }
}
