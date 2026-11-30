<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\Actions\CancelLeaveRequest;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** UI-LEV-01 portal Employee: saldo, pengajuan, dan status milik sendiri. Milik orang lain = 404. */
class MyLeaveController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request, LeaveLedger $ledger)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('LEV.view', new SimulatedResource(['owner_user_id' => $user->id]));
        $employee = Employee::query()->where('user_id', $user->id)->first();
        $requests = $employee ? LeaveRequest::query()->where('employee_id', $employee->id)->with('type')->orderByDesc('id')->limit(20)->get() : collect();
        $mineToWithdraw = ApprovalRequest::query()->where('subject_type', LeaveRequest::class)->whereIn('subject_id', $requests->pluck('id'))->where('requester_id', $user->id)->pluck('subject_id')->flip();

        return view('lev::mine', [
            'employee' => $employee, 'requests' => $requests, 'withdrawable' => $mineToWithdraw,
            'balances' => $employee ? LeaveBalance::query()->where('employee_id', $employee->id)->whereDate('period_end', '>=', BusinessDate::today())->with('type')->orderBy('period_start')->get()
                ->map(fn (LeaveBalance $b) => ['balance' => $b] + $ledger->summary($b)) : collect(),
            'types' => LeaveType::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SubmitLeaveRequest $submit): RedirectResponse
    {
        $data = $this->validated($request);

        // Selalu milik sendiri: employee_id dari formulir tidak pernah dipakai.
        return $this->act(fn () => $submit->handle($request->user(), null, $data, $data['key']), 'lev::lev.ui.submitted_ok', route('lev.mine'));
    }

    public function edit(Request $request, LeaveRequest $leave)
    {
        $this->own($request, $leave);
        abort_if($leave->status() !== 'returned', 404);

        return view('lev::edit', ['leave' => $leave, 'types' => LeaveType::query()->where('status', 'active')->orderBy('name')->get()]);
    }

    public function update(Request $request, LeaveRequest $leave, SubmitLeaveRequest $submit): RedirectResponse
    {
        $this->own($request, $leave);
        $data = $this->validated($request);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $submit->handle($request->user(), $leave, $data, $data['key'], $version), 'lev::lev.ui.submitted_ok', route('lev.mine'));
    }

    public function cancel(Request $request, LeaveRequest $leave, CancelLeaveRequest $cancel): RedirectResponse
    {
        $this->own($request, $leave);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $cancel->handle($request->user(), $leave, $data['reason'], $data['key']), 'lev::lev.ui.cancelled_ok', route('lev.mine'));
    }

    private function own(Request $request, LeaveRequest $leave): void
    {
        abort_if($leave->employee->user_id !== $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate(['leave_type_id' => ['required', 'integer'], 'start_date' => ['required', 'string', 'max:10'], 'end_date' => ['required', 'string', 'max:10'],
            'reason' => ['required', 'string', 'max:500'], 'attachment' => ['nullable', 'file', 'max:5120'], 'key' => ['required', 'string', 'max:100']]);
    }
}
