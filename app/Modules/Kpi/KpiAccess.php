<?php

namespace App\Modules\Kpi;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;
use Illuminate\Validation\ValidationException;

/**
 * Sasaran izin KPI (TODO-DEC-08): template berlaku seluruh perusahaan (menyusunnya butuh scope perusahaan); penilaian mengikuti karyawan dan
 * penempatannya pada periode itu. Urutan kunci: template/karyawan (induk) dulu, baru penilaian.
 */
class KpiAccess
{
    public function __construct(private readonly EmployeeRecordScope $employees) {}

    public function company(): ScopedResource
    {
        return new SimulatedResource([]);
    }

    /** Penempatan yang dipakai periode itu: yang paling akhir bersinggungan dengannya; null untuk yang tidak ditempatkan. */
    public function placement(Employee $employee, string $from, string $to): ?Assignment
    {
        return Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
            ->orderByDesc('start_date')->orderByDesc('id')->first();
    }

    public function subject(Employee $employee, ?Assignment $placement): ScopedResource
    {
        return new SimulatedResource($this->employees->attributes($employee, $placement?->project_id, $placement?->site_id));
    }

    public function lockTemplate(int $id): KpiTemplate
    {
        return KpiTemplate::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Kunci karyawan lalu penilaian. Menolak penilaian milik pelaku sendiri (tidak mengelola nilai sendiri) dan status di luar yang diizinkan.
     *
     * @param  list<string>  $statuses
     */
    public function lockAssessment(User $actor, KpiAssessment $assessment, array $statuses = KpiAssessment::EDITABLE): KpiAssessment
    {
        $this->refuseOwn($actor, Employee::query()->lockForUpdate()->findOrFail($assessment->employee_id));
        $locked = KpiAssessment::query()->lockForUpdate()->findOrFail($assessment->id);

        if (! in_array($locked->getAttribute('status'), $statuses, true)) {
            throw ValidationException::withMessages(['assessment' => __('kpi::kpi.errors.not_editable')]);
        }

        return $locked;
    }

    public function refuseOwn(User $actor, Employee $employee): void
    {
        if ($employee->user_id !== null && $employee->user_id === $actor->getKey()) {
            KpiRules::fail('assessment', 'own_edit');
        }
    }

    /** UX-14: sidik penilaian beserta target, isian, dan hasil terakhirnya. */
    public function version(KpiAssessment $assessment): string
    {
        $row = $assessment->withoutRelations();

        return RecordVersion::of($row, $row->targets()->get(), $row->inputs()->get(), $row->latestResult());
    }

    public function assertVersion(?string $expected, KpiAssessment $current): void
    {
        $row = $current->withoutRelations();
        RecordVersion::assert($expected, $row, $row->targets()->get(), $row->inputs()->get(), $row->latestResult());
    }

    /** Sesudah target atau isian berubah, perhitungan lama usang: harus dihitung ulang sebelum diajukan. */
    public function touch(KpiAssessment $locked, User $actor): void
    {
        $locked->update(['status' => $locked->getAttribute('status') === 'calculated' ? 'assigned' : $locked->getAttribute('status'), 'last_edited_by' => $actor->getKey()]);
    }
}
