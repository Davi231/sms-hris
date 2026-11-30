<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Project\ProjectRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-PRO: Draft -> approval (jenis pro.project, tahap PRO.review) -> Active. Klien harus masih Active dan akhir periode belum lewat. */
class SubmitProject
{
    use Idempotent;

    public function __construct(private readonly ProjectRules $rules, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, Project $project, string $idempotencyKey): ?ApprovalRequest
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        $result = null;

        $this->once('pro.submit.'.$idempotencyKey, function () use ($actor, $project, $idempotencyKey, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $this->rules->assertProject($locked, checkClient: true);

            if ($locked->end_date->toDateString() < BusinessDate::today()) {
                throw ValidationException::withMessages(['end_date' => __('pro::pro.errors.date_past')]);
            }

            $result = $this->engine->submit($locked, 'pro.project', $actor, $locked->code.' · '.$locked->name, 'pro.engine.'.$idempotencyKey);
        });

        return $result;
    }
}
