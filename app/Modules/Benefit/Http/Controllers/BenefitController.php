<?php

namespace App\Modules\Benefit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Benefit\Actions\SaveBenefitProgram;
use App\Modules\Benefit\Actions\SaveEnrollment;
use App\Modules\Benefit\BenefitReconciliation;
use App\Modules\Benefit\Models\BenefitProgram;
use App\Modules\Benefit\Models\Enrollment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Program, kepesertaan menurut scope, dan kepesertaan milik sendiri. */
class BenefitController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, EmployeeRecordScope $scope)
    {
        $user = $request->user();
        $visible = $scope->employees($user, ['BEN.view'])->select('employees.id');

        return view('ben::index', [
            'programs' => BenefitProgram::query()->with('versions')->orderBy('code')->get(),
            'rows' => Enrollment::query()->whereIn('employee_id', $visible)->with(['employee', 'program'])->orderByDesc('effective_from')->orderByDesc('id')->paginate(20),
            'canManage' => Gate::forUser($user)->allows('BEN.manage', new SimulatedResource([])), 'canMaintain' => Gate::forUser($user)->allows('BEN.maintain'),
        ]);
    }

    public function reconciliation(Request $request, BenefitReconciliation $reconciliation, EmployeeRecordScope $scope)
    {
        $periods = PayrollPeriod::query()->where('type', 'regular')->orderByDesc('period_end')->limit(24)->get();
        $period = $periods->firstWhere('id', (int) $request->query('period')) ?? $periods->first();

        return view('ben::reconciliation', ['periods' => $periods, 'period' => $period,
            'exceptions' => $period ? $reconciliation->exceptions($period, $scope->employees($request->user(), ['BEN.reconcile'])->pluck('employees.id')->all()) : collect()]);
    }

    public function program(Request $request, SaveBenefitProgram $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('BEN.manage', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string'], 'name' => ['required', 'string', 'max:120'], 'basis' => ['required', 'string'], 'effective_from' => ['required', 'string'], 'employee_percent' => ['nullable', 'string'], 'employee_fixed' => ['nullable', 'string'],
            'employer_percent' => ['nullable', 'string'], 'employer_fixed' => ['nullable', 'string'], 'basis_cap' => ['nullable', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'ben::ben.ui.done_ok', route('ben.index'));
    }

    public function enroll(Request $request, SaveEnrollment $save): RedirectResponse
    {
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], 'program_id' => ['required', 'integer'], 'member_number' => ['nullable', 'string', 'max:50'], 'status' => ['required', 'string'], 'effective_from' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'ben::ben.ui.done_ok', route('ben.index'));
    }

    public function mine(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();

        return view('ben::mine', ['rows' => $employee ? Enrollment::query()->where('employee_id', $employee->id)->with('program')->orderByDesc('effective_from')->get() : collect()]);
    }
}
