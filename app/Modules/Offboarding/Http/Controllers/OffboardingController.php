<?php

namespace App\Modules\Offboarding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Offboarding\Actions\ProgressOffboarding;
use App\Modules\Offboarding\Actions\SubmitOffboarding;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Support\Approval\ApprovalEngine;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: daftar, pengajuan, persetujuan, checklist, penyelesaian akhir, dan arsip. */
class OffboardingController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $status = in_array($request->query('status'), OffboardingCase::STATUSES, true) ? $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->scope->requests(OffboardingCase::query(), $user, ['OFF.view'])->with('employee')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')))
            ->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('off::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'canCreate' => Gate::forUser($user)->allows('OFF.create')]);
    }

    public function show(Request $request, OffboardingCase $case)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OFF.view', $case);
        $status = $case->getAttribute('status');
        $self = (int) $case->employee->user_id === (int) $user->getKey();
        $can = fn (string $step) => ! $self && in_array($status, ProgressOffboarding::STEPS[$step][1], true)
            && Gate::forUser($user)->allows(ProgressOffboarding::STEPS[$step][0], ProgressOffboarding::STEPS[$step][0] === 'OFF.approve' ? new SimulatedResource($case->scopeAttributes()) : $case);

        return view('off::show', ['case' => $case->load(['employee', 'items']), 'can' => collect(array_keys(ProgressOffboarding::STEPS))->mapWithKeys(fn (string $s) => [$s => $can($s)])->all(),
            'canDecide' => $status === 'in_review' && Gate::forUser($user)->allows('OFF.approve', $case),
            'canResubmit' => $status === 'returned' && Gate::forUser($user)->allows('OFF.submit', $case)]);
    }

    public function store(Request $request, SubmitOffboarding $submit): RedirectResponse
    {
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], ...$this->rules()]);

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key']), 'off::off.ui.submitted_ok', route('off.index'));
    }

    public function resubmit(Request $request, OffboardingCase $case, SubmitOffboarding $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OFF.view', $case);
        $data = $request->validate($this->rules());

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key'], $case), 'off::off.ui.submitted_ok', route('off.show', $case));
    }

    public function decide(Request $request, OffboardingCase $case, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OFF.view', $case);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject,return'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $approval = ApprovalRequest::query()->where('subject_type', OffboardingCase::class)->where('subject_id', $case->id)->where('status', 'in_review')->latest('id')->firstOrFail();

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'off.decide.'.$data['key']), 'off::off.ui.done_ok');
    }

    public function step(Request $request, OffboardingCase $case, string $step, ProgressOffboarding $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OFF.view', $case);
        $data = $request->validate(['item_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:1000'], 'reference' => ['nullable', 'string', 'max:100'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $case, $step, $data, $data['key']), 'off::off.ui.done_ok');
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return ['type' => ['required', 'string'], 'effective_date' => ['required', 'string'], 'reason' => ['required', 'string', 'max:1000'], 'key' => ['required', 'string', 'max:100']];
    }
}
