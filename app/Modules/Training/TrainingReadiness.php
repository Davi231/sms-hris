<?php

namespace App\Modules\Training;

use App\Modules\Config\Parameters;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Training\Models\Certificate;
use App\Modules\Training\Models\Course;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Collection;

/** TRN-004: pelatihan wajib menurut jabatan berlaku hari ini dibandingkan sertifikat terbaru. Tidak memblokir penempatan (TODO-DEC-09). */
class TrainingReadiness
{
    public function __construct(private readonly EmployeeEmploymentReader $employments, private readonly Parameters $parameters) {}

    /** @param Collection<int, Employee> $employees @return Collection<int, array{employee: Employee, course: Course, state: string, expires_on: mixed}> */
    public function lines(Collection $employees): Collection
    {
        $courses = Course::query()->where('status', 'active')->whereNotNull('position_id')->orderBy('code')->get()->groupBy('position_id');
        $days = (int) $this->parameters->get('trn.expiry_reminder_days');
        $certificates = Certificate::query()->current()->whereIn('employee_id', $employees->pluck('id'))->orderBy('issued_on')->get()->keyBy(fn (Certificate $c) => $c->employee_id.':'.$c->course_id);

        return $employees->flatMap(function (Employee $employee) use ($courses, $days, $certificates) {
            $position = $this->employments->on($employee, BusinessDate::now())?->position_id;

            return ($courses->get($position) ?? collect())->map(function (Course $course) use ($employee, $days, $certificates) {
                $certificate = $certificates->get($employee->id.':'.$course->id);

                return ['employee' => $employee, 'course' => $course, 'state' => $certificate?->validity($days) ?? 'missing', 'expires_on' => $certificate?->expires_on];
            });
        })->values();
    }
}
