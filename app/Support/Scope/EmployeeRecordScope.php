<?php

namespace App\Support\Scope;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR data milik karyawan (cuti, lembur): company; unit (karyawan unit itu hari ini); proyek/site/wilayah. Bawahan dan lainnya
 * ditolak (default deny). Kueri permintaan harus punya kolom employee_id, project_id, dan site_id.
 */
class EmployeeRecordScope
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly EmployeeEmploymentReader $employments) {}

    /**
     * Atribut scope data seorang karyawan: unit hari ini (HR), proyek/site/wilayah (atasan), dan pemilik akun. TODO-DEC-08
     *
     * @return array<string, mixed>
     */
    public function attributes(Employee $employee, ?int $projectId, ?int $siteId): array
    {
        $unit = $this->employments->on($employee, BusinessDate::now())?->unit_id;
        $region = $siteId ? Site::query()->whereKey($siteId)->value('region_id') : null;

        return ['unit' => $unit ? [$unit] : [], 'project' => $projectId ? [$projectId] : [], 'site' => $siteId ? [$siteId] : [], 'region' => $region ? [(int) $region] : []]
            + ($employee->user_id ? ['owner_user_id' => $employee->user_id] : []);
    }

    /** Karyawan sebagai objek izin, menurut penempatannya pada tanggal itu. */
    public function subject(Employee $employee, ?string $date = null): ScopedResource
    {
        $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering($date ?? BusinessDate::today())->first();

        return new SimulatedResource($this->attributes($employee, $placement?->project_id, $placement?->site_id));
    }

    /** @param list<string> $permissions */
    public function requests(Builder $query, User $user, array $permissions): Builder
    {
        $refs = $this->refs($user, $permissions);

        if ($refs === null) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($refs, $table) {
            $q->whereRaw('1 = 0')->orWhereIn("{$table}.project_id", $refs['project'])->orWhereIn("{$table}.site_id", $refs['site'])
                ->orWhereIn("{$table}.site_id", Site::query()->whereIn('region_id', $refs['region'])->select('id'));

            if ($refs['unit'] !== []) {
                $q->orWhereIn("{$table}.employee_id", $this->employments->employeeIdsWhere('unit_id', $refs['unit'], BusinessDate::now()));
            }
        });
    }

    /** Karyawan dalam jangkauan (menurut unit atau penempatan berjalan). @param list<string> $permissions */
    public function employees(User $user, array $permissions): Builder
    {
        $refs = $this->refs($user, $permissions);
        $query = Employee::query();

        if ($refs === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($refs) {
            $placed = Assignment::query()->covering(BusinessDate::today())->where(fn ($w) => $w->whereIn('assignments.project_id', $refs['project'])->orWhereIn('assignments.site_id', $refs['site'])
                ->orWhereIn('assignments.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id')))->select('assignments.employee_id');
            $q->whereIn('employees.id', $placed);

            if ($refs['unit'] !== []) {
                $q->orWhereIn('employees.id', $this->employments->employeeIdsWhere('unit_id', $refs['unit'], BusinessDate::now()));
            }
        });
    }

    /** @param list<string> $permissions @return array{project: list<int>, site: list<int>, region: list<int>, unit: list<int>}|null null = seluruh perusahaan */
    private function refs(User $user, array $permissions): ?array
    {
        $refs = ['project' => [], 'site' => [], 'region' => [], 'unit' => []];

        foreach ($permissions as $permission) {
            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                foreach ($grant->scopes as $scope) {
                    if ($scope['type'] === ScopeType::Company) {
                        return null;
                    }

                    if ($scope['ref'] !== null && array_key_exists($scope['type']->value, $refs)) {
                        $refs[$scope['type']->value][] = $scope['ref'];
                    }
                }
            }
        }

        return $refs;
    }
}
