<?php

namespace App\Modules\Form\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** FRM-003: template terbit ditugaskan ke satu layanan, proyek, atau karyawan sejak hari ini atau nanti, tanpa periode bertumpang tindih. */
class AssignFormTemplate
{
    use DraftLock, Idempotent;

    private const COLUMNS = ['service' => 'service_type_id', 'project' => 'project_id', 'employee' => 'employee_id'];

    public function __construct(private readonly FormAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{target_type?: ?string, target_id?: mixed, starts_on?: ?string, ends_on?: ?string} $data */
    public function handle(User $actor, FormTemplate $template, array $data, string $idempotencyKey): ?FormAssignment
    {
        Gate::forUser($actor)->authorize('FRM.assign');

        $type = (string) ($data['target_type'] ?? '');

        if (! in_array($type, FormAssignment::TARGETS, true)) {
            throw ValidationException::withMessages(['target_type' => __('frm::frm.errors.target_type')]);
        }

        $id = (int) ($data['target_id'] ?? 0);
        $target = match ($type) {
            'service' => ServiceType::query()->where('is_active', true)->find($id),
            'project' => Project::query()->whereNotIn('status', ['closed', 'cancelled'])->find($id),
            default => Employee::query()->where('status', 'active')->find($id),
        } ?? throw ValidationException::withMessages(['target_id' => __('frm::frm.errors.target')]);
        $from = ShiftRules::date($data['starts_on'] ?? null, 'starts_on');

        Gate::forUser($actor)->authorize('FRM.assign', match ($type) {
            'service' => $this->access->company(),
            'project' => $this->access->project($target->id),
            default => $this->access->employee($target, $from),
        });

        $result = null;

        $this->once('frm.assign.'.$idempotencyKey, function () use ($actor, $template, $data, $type, $target, $from, &$result) {
            $locked = $this->lockTemplate($template->id); // dua penugasan template yang sama berurutan

            if ($locked->status !== 'published') {
                throw ValidationException::withMessages(['template' => __('frm::frm.errors.not_published')]);
            }

            if ($from < BusinessDate::today()) {
                throw ValidationException::withMessages(['starts_on' => __('frm::frm.errors.past')]);
            }

            $to = empty($data['ends_on']) ? null : ShiftRules::date($data['ends_on'], 'ends_on');

            if ($to !== null && $to < $from) {
                throw ValidationException::withMessages(['ends_on' => __('frm::frm.errors.ends_before')]);
            }

            $column = self::COLUMNS[$type];
            $overlaps = FormAssignment::query()->where('template_id', $locked->id)->where('status', 'active')->where('target_type', $type)->where($column, $target->id)
                ->when($to !== null, fn ($q) => $q->whereDate('starts_on', '<=', $to))->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['starts_on' => __('frm::frm.errors.overlap')]);
            }

            $row = FormAssignment::create(['template_id' => $locked->id, 'target_type' => $type, $column => $target->id, 'starts_on' => $from, 'ends_on' => $to, 'status' => 'active', 'created_by' => $actor->getKey()]);
            $this->audit->record('form.assignment.created', actor: $actor, object: $row, metadata: ['template' => $locked->code, 'target' => $type.':'.$target->id, 'from' => $from, 'to' => $to]);

            $result = $row->fresh();
        });

        return $result;
    }
}
