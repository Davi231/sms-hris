<?php

namespace App\Modules\Overtime\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\RealizeOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Overtime\OvertimeCalculator;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** UI-OVT-01 portal Employee: pengajuan, status, dan realisasi milik sendiri. Milik orang lain = 404. */
class MyOvertimeController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OVT.view', new SimulatedResource(['owner_user_id' => $user->id]));
        $employee = Employee::query()->where('user_id', $user->id)->first();
        $requests = $employee ? OvertimeRequest::query()->where('employee_id', $employee->id)->orderByDesc('work_date')->orderByDesc('id')->limit(20)->get() : collect();
        $withdrawable = ApprovalRequest::query()->where('subject_type', OvertimeRequest::class)->whereIn('subject_id', $requests->pluck('id'))->where('requester_id', $user->id)->pluck('subject_id')->flip();

        return view('ovt::mine', ['employee' => $employee, 'requests' => $requests, 'withdrawable' => $withdrawable]);
    }

    public function store(Request $request, SubmitOvertime $submit): RedirectResponse
    {
        $data = $this->validated($request);

        return $this->act(fn () => $submit->handle($request->user(), null, $data, $data['key']), 'ovt::ovt.ui.submitted_ok', route('ovt.mine'));
    }

    public function edit(Request $request, OvertimeRequest $overtime)
    {
        $this->own($request, $overtime);
        abort_if($overtime->status() !== 'returned', 404);

        return view('ovt::edit', ['overtime' => $overtime, 'times' => [
            'start_time' => $overtime->planned_start->copy()->setTimezone($overtime->timezone)->format('H:i'),
            'end_time' => $overtime->planned_end->copy()->setTimezone($overtime->timezone)->format('H:i'),
        ]]);
    }

    public function update(Request $request, OvertimeRequest $overtime, SubmitOvertime $submit): RedirectResponse
    {
        $this->own($request, $overtime);
        $data = $this->validated($request);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $submit->handle($request->user(), $overtime, $data, $data['key'], $version), 'ovt::ovt.ui.submitted_ok', route('ovt.mine'));
    }

    public function realizeForm(Request $request, OvertimeRequest $overtime, OvertimeCalculator $calculator)
    {
        $this->own($request, $overtime);
        abort_unless(in_array($overtime->getAttribute('status'), ['approved', 'realized'], true), 404);

        return view('ovt::realize', ['overtime' => $overtime, 'measured' => $calculator->fromAttendance($overtime)]);
    }

    public function realize(Request $request, OvertimeRequest $overtime, RealizeOvertime $realize): RedirectResponse
    {
        $this->own($request, $overtime);
        $data = $request->validate(['start_time' => ['nullable', 'string', 'max:5'], 'end_time' => ['nullable', 'string', 'max:5'], 'evidence' => ['nullable', 'file', 'max:5120'],
            'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $realize->handle($request->user(), $overtime, $data, $data['key']), 'ovt::ovt.ui.realized_ok', route('ovt.mine'));
    }

    public function cancel(Request $request, OvertimeRequest $overtime, CancelOvertime $cancel): RedirectResponse
    {
        $this->own($request, $overtime);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $cancel->handle($request->user(), $overtime, $data['reason'], $data['key']), 'ovt::ovt.ui.cancelled_ok', route('ovt.mine'));
    }

    private function own(Request $request, OvertimeRequest $overtime): void
    {
        abort_if($overtime->employee->user_id !== $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate(['work_date' => ['required', 'string', 'max:10'], 'start_time' => ['required', 'string', 'max:5'], 'end_time' => ['required', 'string', 'max:5'],
            'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
    }
}
