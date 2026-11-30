<?php

namespace App\Modules\Assignment\Actions;

use App\Models\User;
use App\Modules\Assignment\AssignmentIntegrations;
use App\Modules\Assignment\AssignmentRules;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Perpanjang atau akhiri penempatan yang belum selesai, dengan alasan. Tanggal selesai paling awal = kemarin menurut zona site ("diakhiri mulai
 * hari ini"), jadi hari yang sudah lewat tidak ditulis ulang. Perpanjangan hanya pada proyek Aktif dan tidak boleh bentrok; pemendekan juga
 * boleh pada proyek yang sedang ditutup.
 */
class ChangeAssignmentEnd
{
    use Idempotent;

    public function __construct(private readonly AssignmentRules $rules, private readonly AssignmentIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Assignment $assignment, string $endDate, ?string $reason, string $idempotencyKey, ?string $overfillReason = null, ?string $expectedVersion = null): ?Assignment
    {
        Gate::forUser($actor)->authorize('ASN.manage', $assignment);

        $result = null;

        $this->once('asn.end.'.$idempotencyKey, function () use ($actor, $assignment, $endDate, $reason, $overfillReason, $expectedVersion, &$result) {
            Employee::query()->lockForUpdate()->find($assignment->employee_id);
            $project = Project::query()->lockForUpdate()->findOrFail($assignment->project_id);
            $site = Site::query()->lockForUpdate()->findOrFail($assignment->site_id); // tidak berpacu dengan penonaktifan site
            $row = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);
            RecordVersion::assert($expectedVersion, $row);
            $reason = AssignmentRules::reason($reason);

            if ($row->cancelled_at !== null || $row->end_date->toDateString() < $row->site->today()) {
                throw ValidationException::withMessages(['assignment' => __('asn::asn.errors.not_editable')]);
            }

            $new = AssignmentRules::date($endDate, 'end_date');
            $before = $row->end_date;
            $earliest = $this->rules->earliestEnd($row->site);
            $error = match (true) {
                $new->toDateString() === $before->toDateString() => __('asn::asn.errors.end_same'),
                $new->toDateString() < $row->start_date->toDateString() => __('asn::asn.errors.period'),
                $new->toDateString() < $earliest => __('asn::asn.errors.end_past', ['date' => DateText::date($earliest)]),
                $new->gt($before) && $project->status !== 'active' => __('asn::asn.errors.extend_closed'),
                $new->gt($before) && $site->status !== 'active' => __('asn::asn.errors.site'),
                $new->gt($before) && $new->toDateString() > $project->end_date->toDateString() => __('asn::asn.errors.end_after_project', ['date' => DateText::date($project->end_date)]),
                default => null,
            };

            if ($error !== null) {
                throw ValidationException::withMessages(['end_date' => $error]);
            }

            if ($new->lt($before)) {
                $this->integrations->assertPeriodFree($row, $new->toDateString(), 'end_date');
            }

            $row->end_date = $new;

            if ($new->gt($before) && ($overlaps = $this->rules->overlaps($row, $actor)) !== []) {
                throw ValidationException::withMessages(['end_date' => $overlaps]);
            }

            // Perpanjangan: plafon kuota diperiksa hanya untuk hari tambahan.
            $notes = [];

            if ($new->gt($before)) {
                $added = (clone $row)->setAttribute('start_date', $before->copy()->addDay());
                $ceiling = $this->integrations->check($added, $actor, [], $overfillReason);

                if ($ceiling['errors'] !== []) {
                    throw ValidationException::withMessages($ceiling['errors']);
                }

                $notes = $ceiling['notes'];
            }

            $row->fill(['last_edited_by' => $actor->getKey()])->save();
            $summary = ['end_date' => ['before' => $before->toDateString(), 'after' => $new->toDateString()]] + $notes;
            AssignmentChange::create(['assignment_id' => $row->id, 'kind' => 'ended', 'summary' => $summary, 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('assignment.end_changed', actor: $actor, object: $row, critical: true, metadata: ['before' => $before->toDateString(), 'after' => $new->toDateString(), 'reason' => $reason] + $notes);

            $result = $row->fresh();
        });

        return $result;
    }
}
