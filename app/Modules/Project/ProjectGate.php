<?php

namespace App\Modules\Project;

use App\Modules\Project\Models\Project;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** UAT-PRO: proyek yang tidak Active (draf, closing, closed) atau di luar periodenya tidak menerima assignment baru. ASN memanggil ini. */
class ProjectGate
{
    /** @throws ValidationException */
    public function assertCanReceiveAssignments(Project|int $project, ?CarbonInterface $on = null): Project
    {
        $project = $project instanceof Project ? $project->fresh() : Project::query()->find($project);
        $day = ($on ?? BusinessDate::now())->toDateString();

        if ($project === null || $project->status !== 'active') {
            throw ValidationException::withMessages(['project' => __('pro::pro.errors.not_active')]);
        }

        if ($day < $project->start_date->toDateString() || $day > $project->end_date->toDateString()) {
            throw ValidationException::withMessages(['project' => __('pro::pro.errors.outside_period')]);
        }

        return $project;
    }
}
