<?php

namespace App\Modules\Organization\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Organization\OrgRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Mengajukan perubahan organisasi ke approval (jenis org.unit | org.position | org.supervisor). Aturan diperiksa ulang sebelum diajukan. */
class SubmitOrgChange
{
    use Idempotent;

    public const TYPES = [OrgUnitVersion::class => 'org.unit', OrgPositionVersion::class => 'org.position', OrgSupervisorLink::class => 'org.supervisor'];

    public function __construct(private readonly OrgRules $rules, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, Model $change, string $idempotencyKey): ?ApprovalRequest
    {
        Gate::forUser($actor)->authorize('ORG.submit', $change);

        $result = null;

        $this->once('org.submit.'.$idempotencyKey, function () use ($actor, $change, $idempotencyKey, &$result) {
            $this->rules->assertChange($change->fresh());
            $result = $this->engine->submit($change->fresh(), self::TYPES[$change::class], $actor, $this->label($change), 'org.engine.'.$idempotencyKey);
        });

        return $result;
    }

    private function label(Model $change): string
    {
        return match (true) {
            $change instanceof OrgUnitVersion => $change->unit->code.' · '.$change->name,
            $change instanceof OrgPositionVersion => $change->position->code.' · '.$change->name,
            default => ($change->subject?->name ?? '').' → '.($change->supervisor?->name ?? '–'),
        };
    }
}
