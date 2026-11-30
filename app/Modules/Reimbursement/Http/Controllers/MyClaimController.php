<?php

namespace App\Modules\Reimbursement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Reimbursement\Actions\CancelClaim;
use App\Modules\Reimbursement\Actions\SubmitClaim;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: klaim milik sendiri. Klaim orang lain: 404. */
class MyClaimController extends Controller
{
    use RespondsWithFeedback, ServesEvidence;

    public function index(Request $request)
    {
        $user = $request->user();
        $own = new SimulatedResource(['owner_user_id' => $user->getKey()]);
        Gate::forUser($user)->authorize('REI.view', $own);
        $employee = Employee::query()->where('user_id', $user->getKey())->first();

        return view('rei::mine', ['employee' => $employee, 'canCreate' => $employee !== null && Gate::forUser($user)->allows('REI.submit', $own),
            'rows' => $employee ? ReimbursementClaim::query()->where('employee_id', $employee->id)->with('category')->orderByDesc('id')->paginate(15) : null]);
    }

    public function create()
    {
        return view('rei::form', ['claim' => null, 'categories' => ClaimCategory::query()->where('status', 'active')->orderBy('name')->get()]);
    }

    public function store(Request $request, SubmitClaim $submit): RedirectResponse
    {
        $data = $this->data($request);

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key']), 'rei::rei.ui.submitted_ok', route('rei.mine'));
    }

    public function show(Request $request, ReimbursementClaim $claim)
    {
        $this->own($request, $claim);

        return view('rei::mine_show', ['claim' => $claim->load(['category', 'versions']),
            'categories' => $claim->getAttribute('status') === 'returned' ? ClaimCategory::query()->where('status', 'active')->orderBy('name')->get() : collect()]);
    }

    public function update(Request $request, ReimbursementClaim $claim, SubmitClaim $submit): RedirectResponse
    {
        $this->own($request, $claim);
        $data = $this->data($request);

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key'], $claim), 'rei::rei.ui.submitted_ok', route('rei.mine'));
    }

    public function cancel(Request $request, ReimbursementClaim $claim, CancelClaim $cancel): RedirectResponse
    {
        $this->own($request, $claim);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $cancel->handle($request->user(), $claim, $data['reason'], $data['key']), 'rei::rei.ui.done_ok', route('rei.mine'));
    }

    public function evidence(Request $request, ReimbursementClaim $claim, AuditLogger $audit)
    {
        $this->own($request, $claim);

        return $this->serve($request->user(), $claim, $audit);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return $request->validate(['category_id' => ['required', 'integer'], 'expense_date' => ['required', 'string'], 'amount' => ['required', 'string', 'max:12'], 'description' => ['required', 'string', 'max:500'], 'evidence' => ['nullable', 'file'], 'key' => ['required', 'string', 'max:100']]);
    }

    private function own(Request $request, ReimbursementClaim $claim): void
    {
        abort_unless((int) $claim->employee->user_id === (int) $request->user()->getKey(), 404);
        Gate::forUser($request->user())->authorize('REI.view', $claim);
    }
}
