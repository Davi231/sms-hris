<?php

namespace App\Modules\Work\Actions;

use App\Models\User;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\Models\WorkReportPhoto;
use App\Modules\Work\ReportAccess;
use App\Modules\Work\WorkRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;

/** Melepas foto dari draf. Berkas tetap disimpan (revisi lama masih merujuknya; retensi belum diputuskan, TODO-DEC-03). */
class RemoveWorkPhotos
{
    use Idempotent;

    public function __construct(private readonly ReportAccess $access, private readonly AuditLogger $audit) {}

    /** @param list<int> $photoIds foto dari revisi mana pun milik laporan ini */
    public function handle(User $actor, WorkReport $report, array $photoIds, string $idempotencyKey): ?WorkReport
    {
        $this->access->authorizeOwn($actor);

        $result = null;

        $this->once('wrk.unphoto.'.$idempotencyKey, function () use ($actor, $report, $photoIds, &$result) {
            $employee = $this->access->lockEmployee($actor);
            $current = WorkReport::query()->where('employee_id', $employee->id)->lockForUpdate()->findOrFail($report->id);

            if (! in_array($current->status(), WorkReport::EDITABLE, true)) {
                WorkRules::fail('report', 'not_editable');
            }

            $targets = WorkReportPhoto::query()->whereKey($photoIds)->whereIn('version_id', $current->versions()->reorder()->select('id'))->get();
            $version = WorkRules::draftRevision($current);
            $removed = $targets->sum(fn (WorkReportPhoto $p) => $version->photos()->where('field_key', $p->field_key)->where('sha256', $p->sha256)->get()->each->delete()->count());

            if ($removed > 0) {
                $current->update(['last_edited_by' => $actor->getKey()]);
                $this->audit->record('work.photo.removed', actor: $actor, object: $current, version: $current->revision, metadata: ['count' => $removed]);
            }

            $result = $current->fresh();
        });

        return $result;
    }
}
