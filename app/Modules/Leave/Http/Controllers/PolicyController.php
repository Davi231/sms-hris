<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leave\Actions\AdjustLeaveBalance;
use App\Modules\Leave\Actions\DeactivateLeaveType;
use App\Modules\Leave\Actions\GrantLeaveBalance;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** LEV-001 Management: jenis cuti dan saldo. */
class PolicyController extends Controller
{
    use RespondsWithFeedback;

    private const FLAGS = ['uses_balance', 'requires_attachment', 'is_paid'];

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly LeaveAccess $access) {}

    public function balances(Request $request, LeaveLedger $ledger)
    {
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $employees = $this->scope->employees($request->user(), ['LEV.view'])->where('status', 'active')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)))
            ->orderBy('full_name')->paginate(20)->withPath($request->url())->appends($request->query());
        $balances = LeaveBalance::query()->whereIn('employee_id', $employees->getCollection()->pluck('id'))->with('type')->orderByDesc('period_start')->get();

        return view('lev::balances', [
            'employees' => $employees, 'search' => $search, 'balances' => $balances->groupBy('employee_id'),
            'summaries' => $balances->mapWithKeys(fn (LeaveBalance $b) => [$b->id => $ledger->summary($b)])->all(),
            'versions' => $balances->mapWithKeys(fn (LeaveBalance $b) => [$b->id => $b->entries()->get()])->all(),
            'types' => LeaveType::query()->where('status', 'active')->where('uses_balance', true)->orderBy('name')->pluck('name', 'id'), 'canUpdate' => Access::allows('LEV.update'),
        ]);
    }

    public function grant(Request $request, GrantLeaveBalance $grant): RedirectResponse
    {
        $data = $request->validate(['employee_numbers' => ['required', 'string', 'max:4000'], 'leave_type_id' => ['required', 'integer'], 'period_start' => ['required', 'string', 'max:10'], 'period_end' => ['required', 'string', 'max:10'],
            'days' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $numbers = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $data['employee_numbers']) ?: [])));
        $ids = $this->scope->employees($request->user(), ['LEV.update'])->whereIn('employee_number', $numbers)->pluck('id')->all();

        if ($numbers === [] || count($ids) !== count($numbers)) {
            throw ValidationException::withMessages(['employee_numbers' => __('lev::lev.errors.unknown_employee')]);
        }

        return $this->act(fn () => $grant->handle($request->user(), ['employee_ids' => $ids] + $data, $data['key']), 'lev::lev.ui.saved_ok', route('lev.balances'));
    }

    public function adjust(Request $request, LeaveBalance $balance, AdjustLeaveBalance $adjust): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('LEV.update', $this->access->employee($balance->employee));
        $data = $request->validate(['days' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $adjust->handle($request->user(), $balance, (int) $data['days'], $data['reason'], $data['key'], $version), 'lev::lev.ui.saved_ok', route('lev.balances'));
    }

    public function types()
    {
        return view('lev::types', ['types' => LeaveType::query()->orderBy('status')->orderBy('name')->get(),
            'canCreate' => Gate::allows('LEV.create', $this->access->company()), 'canUpdate' => Gate::allows('LEV.update', $this->access->company())]);
    }

    public function storeType(Request $request, SaveLeaveType $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('LEV.create', $this->access->company());
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:100'], 'uses_balance' => ['required', 'boolean'], 'requires_attachment' => ['required', 'boolean'], 'is_paid' => ['required', 'boolean'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'lev::lev.ui.saved_ok', route('lev.types'));
    }

    public function updateType(Request $request, LeaveType $type, SaveLeaveType $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('LEV.update', $this->access->company());
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'uses_balance' => ['nullable', 'boolean'], 'requires_attachment' => ['nullable', 'boolean'], 'is_paid' => ['nullable', 'boolean'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);
        $fields = collect($data)->only(['name', ...self::FLAGS])->reject(fn ($value) => $value === null)->all();

        return $this->act(fn () => $save->handle($request->user(), $type, $fields, $data['key'], $version), 'lev::lev.ui.saved_ok', route('lev.types'));
    }

    public function deactivateType(Request $request, LeaveType $type, DeactivateLeaveType $off): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('LEV.update', $this->access->company());
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $off->handle($request->user(), $type, $data['reason'] ?? null, $data['key']), 'lev::lev.ui.saved_ok', route('lev.types'));
    }
}
