<?php

namespace App\Modules\Work\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\WorkRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** WRK-004: keputusan pemeriksa dari halaman laporan, lewat mesin persetujuan (tanpa self-approval; idempotensi di mesin). */
class ReviewWorkReport
{
    public function __construct(private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, WorkReport $report, string $decision, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?WorkReport
    {
        Gate::forUser($actor)->authorize('WRK.review', $report);
        $fresh = $report->fresh();
        RecordVersion::assert($expectedVersion, $fresh, $fresh->current());
        $approval = ApprovalRequest::query()->where('subject_type', WorkReport::class)->where('subject_id', $fresh->id)->where('status', 'in_review')->latest('id')->first()
            ?? WorkRules::fail('report', 'not_in_review');

        return $this->engine->decide($approval, $actor, $decision, $note, 'wrk.review.'.$idempotencyKey) === null ? null : $fresh->fresh();
    }
}
