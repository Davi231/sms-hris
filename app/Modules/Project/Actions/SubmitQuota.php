<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\ProjectRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Mengajukan kuota ke approval (jenis pro.quota, tahap PRO.review). Aturan diperiksa ulang sebelum diajukan. */
class SubmitQuota
{
    use Idempotent;

    public function __construct(private readonly ProjectRules $rules, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, ProjectQuota $quota, string $idempotencyKey): ?ApprovalRequest
    {
        Gate::forUser($actor)->authorize('PRO.manage', Project::query()->findOrFail($quota->project_id));

        $result = null;

        $this->once('pro.quota.submit.'.$idempotencyKey, function () use ($actor, $quota, $idempotencyKey, &$result) {
            Project::query()->lockForUpdate()->findOrFail($quota->project_id); // induk dulu, searah dengan simpan dan persetujuan kuota
            $fresh = ProjectQuota::query()->lockForUpdate()->findOrFail($quota->id);
            $this->rules->assertQuota($fresh);
            $result = $this->engine->submit($fresh, 'pro.quota', $actor, $fresh->project->code.' · '.__('pro::pro.ui.quota_label', ['quota' => $fresh->quota]), 'pro.engine.q.'.$idempotencyKey);
        });

        return $result;
    }
}
