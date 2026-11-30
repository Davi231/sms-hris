<?php

namespace App\Modules\Form;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use Illuminate\Support\Collection;

/**
 * Template yang berlaku bagi seorang karyawan pada satu tanggal (dipakai WRK). Tingkat paling khusus menang (individu, lalu proyek, lalu
 * layanan) dan semua template pada tingkat itu berlaku. Template tanpa versi berlaku atau sudah dipensiunkan dilewati, sehingga tingkat yang
 * lebih umum mengambil alih. Keputusan pemilik proyek 2026-11-29 (TODO-DEC-03).
 */
class FormResolver
{
    private const LEVELS = ['employee', 'project', 'service'];

    /** @return Collection<int, array{level: string, assignment: FormAssignment, template: FormTemplate, version: FormTemplateVersion}> */
    public function for(Employee $employee, string $date): Collection
    {
        $placements = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering($date)->with('project')->get();
        $refs = ['employee' => [$employee->id], 'project' => $placements->pluck('project_id')->unique()->all(), 'service' => $placements->pluck('project.service_type_id')->unique()->all()];
        $columns = ['employee' => 'employee_id', 'project' => 'project_id', 'service' => 'service_type_id'];

        foreach (self::LEVELS as $level) {
            $found = FormAssignment::query()->where('status', 'active')->where('target_type', $level)->whereIn($columns[$level], $refs[$level])
                ->whereDate('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))->with('template')->orderBy('template_id')->orderBy('id')->get()
                ->unique('template_id')
                ->map(fn (FormAssignment $a) => $a->template->retiredBy($date) || ($version = $a->template->versionOn($date)) === null ? null
                    : ['level' => $level, 'assignment' => $a, 'template' => $a->template, 'version' => $version])
                ->filter()->values();

            if ($found->isNotEmpty()) {
                return $found;
            }
        }

        return collect();
    }
}
