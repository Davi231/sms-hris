<?php

namespace App\Modules\Reimbursement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Reimbursement\Actions\ProgressClaim;
use App\Modules\Reimbursement\Actions\SaveClaimCategory;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: daftar klaim sesuai scope, keputusan, pembayaran, bukti, dan kategori. */
class ClaimController extends Controller
{
    use RespondsWithFeedback, ServesEvidence;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ReimbursementClaim::STATUSES, true) ? $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->scope->requests(ReimbursementClaim::query(), $user, ['REI.view'])->with(['employee', 'category'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')))
            ->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('rei::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'canConfigure' => Gate::forUser($user)->allows('REI.configure')]);
    }

    public function show(Request $request, ReimbursementClaim $claim)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('REI.view', $claim);
        $status = $claim->getAttribute('status');
        $party = in_array((int) $user->getKey(), array_filter([(int) $claim->employee->user_id, (int) $claim->created_by, (int) $claim->approved_by]), true);
        $finance = ! $party && Gate::forUser($user)->allows('REI.payment', $claim);
        $payroll = ! $party && Gate::forUser($user)->allows('PAY.adjust');

        return view('rei::show', ['claim' => $claim->load(['employee', 'category', 'period', 'versions']),
            'canDownload' => Gate::forUser($user)->allows('REI.download', $claim),
            'canRevoke' => $status === 'approved' && ! in_array((int) $user->getKey(), array_filter([(int) $claim->employee->user_id, (int) $claim->created_by]), true) && Gate::forUser($user)->allows('REI.approve', new SimulatedResource($claim->scopeAttributes())),
            'canDecide' => $status === 'in_review' && Gate::forUser($user)->allows('REI.approve', $claim),
            'finance' => $finance, 'payroll' => $payroll,
            'periods' => $status === 'approved' && $payroll ? PayrollPeriod::query()->whereIn('status', ['open', 'cutoff', 'calculated', 'reviewed'])->orderByDesc('id')->get()->filter(fn (PayrollPeriod $p) => Gate::forUser($user)->allows('PAY.adjust', $p)) : collect()]);
    }

    public function decide(Request $request, ReimbursementClaim $claim, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('REI.view', $claim);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject,return'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $approval = ApprovalRequest::query()->where('subject_type', ReimbursementClaim::class)->where('subject_id', $claim->id)->where('status', 'in_review')->latest('id')->firstOrFail();

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'rei.decide.'.$data['key']), 'rei::rei.ui.done_ok');
    }

    public function step(Request $request, ReimbursementClaim $claim, string $step, ProgressClaim $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('REI.view', $claim);
        $data = $request->validate(['period_id' => ['nullable', 'integer'], 'reference' => ['nullable', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $claim, $step, $data, $data['key']), 'rei::rei.ui.done_ok');
    }

    public function evidence(Request $request, ReimbursementClaim $claim, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('REI.view', $claim);
        Gate::forUser($request->user())->authorize('REI.download', $claim);

        return $this->serve($request->user(), $claim, $audit);
    }

    public function categories(Request $request)
    {
        Gate::forUser($request->user())->authorize('REI.configure', new SimulatedResource([]));

        return view('rei::categories', ['categories' => ClaimCategory::query()->orderBy('code')->get()->each(fn ($c) => $c->setAttribute('record_version', RecordVersion::of($c, $c->limits()->get()))), 'today' => BusinessDate::today()]);
    }

    public function storeCategory(Request $request, SaveClaimCategory $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('REI.configure', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], ...$this->rules()]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'rei::rei.ui.done_ok', route('rei.categories'));
    }

    public function updateCategory(Request $request, ClaimCategory $category, SaveClaimCategory $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('REI.configure', new SimulatedResource([]));
        $data = $request->validate($this->rules());
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key'], $category, $version), 'rei::rei.ui.done_ok', route('rei.categories'));
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'limit_amount' => ['nullable', 'string', 'max:12'], 'effective_from' => ['nullable', 'string', 'max:10'], 'status' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']];
    }
}
