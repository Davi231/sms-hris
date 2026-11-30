<?php

namespace App\Modules\Form\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Form\Actions\AssignFormTemplate;
use App\Modules\Form\Actions\EndFormAssignment;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Penugasan template (FRM.assign menurut scope sasaran). */
class AssignmentController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly FormAccess $access) {}

    public function store(Request $request, FormTemplate $template, AssignFormTemplate $assign, EmployeeRecordScope $scope): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['target_type' => ['required', 'in:service,project,employee'], 'service_type_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'],
            'employee_number' => ['nullable', 'string', 'max:30'], 'starts_on' => ['required', 'string', 'max:10'], 'ends_on' => ['nullable', 'string', 'max:10'], 'key' => ['required', 'string', 'max:100']]);

        // Di luar scope tetap 404 (bukan pesan penolakan pada halaman).
        if ($data['target_type'] === 'service') {
            Gate::forUser($user)->authorize('FRM.assign', $this->access->company());
        } elseif ($data['target_type'] === 'project' && ! empty($data['project_id'])) {
            Gate::forUser($user)->authorize('FRM.assign', $this->access->project((int) $data['project_id']));
        }

        $target = match ($data['target_type']) {
            'service' => $data['service_type_id'] ?? 0,
            'project' => $data['project_id'] ?? 0,
            // Di luar akses tidak dibedakan dari nomor yang tidak ada.
            default => $scope->employees($user, ['FRM.assign'])->where('employee_number', trim((string) ($data['employee_number'] ?? '')))->value('employees.id')
                ?? throw ValidationException::withMessages(['employee_number' => __('frm::frm.errors.unknown_employee')]),
        };

        return $this->act(fn () => $assign->handle($user, $template, $data + ['target_id' => $target], $data['key']), 'frm::frm.ui.assigned_ok', route('frm.show', $template));
    }

    public function end(Request $request, FormTemplate $template, FormAssignment $assignment, EndFormAssignment $end): RedirectResponse
    {
        abort_if($assignment->template_id !== $template->id, 404);
        Gate::forUser($request->user())->authorize('FRM.assign', $assignment);
        $data = $request->validate(['ends_on' => ['nullable', 'string', 'max:10'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $end->handle($request->user(), $assignment, $data, $data['key'], $version), 'frm::frm.ui.ended_ok', route('frm.show', $template));
    }
}
