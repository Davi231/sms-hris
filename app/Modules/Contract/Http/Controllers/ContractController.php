<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Contract\Actions\GenerateContracts;
use App\Modules\Contract\Actions\ProgressContract;
use App\Modules\Contract\Actions\SaveContractTemplate;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\Actions\SubmitContractTemplate;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\MergeData;
use App\Modules\Contract\Models\Contract;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Contract\Models\TemplateVersion;
use App\Modules\Employee\Models\Employee;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Management: daftar, generate, rincian, persetujuan, siklus, unduh, dan template. Dibatasi scope dan field. */
class ContractController extends Controller
{
    use RespondsWithFeedback, ServesContracts;

    public function __construct(private readonly ContractAccess $access, private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $status = in_array($request->query('status'), Contract::STATUSES, true) ? $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->scope->requests(Contract::query(), $user, ['CTR.view'])->with(['employee', 'template'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id'))))
            ->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('ctr::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'canCreate' => Gate::allows('CTR.create')]);
    }

    public function generateForm(Request $request)
    {
        $user = $request->user();

        return view('ctr::generate', ['templates' => ContractTemplate::query()->where('status', 'active')->orderBy('code')->get(),
            'employees' => $this->scope->employees($user, ['CTR.create'])->whereIn('status', ['draft', 'validated', 'active'])->orderBy('full_name')->limit(200)->get()]);
    }

    public function generate(Request $request, GenerateContracts $generate): RedirectResponse
    {
        $data = $request->validate(['template_id' => ['required', 'integer'], 'employee_ids' => ['required', 'array'], 'employee_ids.*' => ['integer'], 'start_date' => ['required', 'string'], 'end_date' => ['nullable', 'string'], 'salary' => ['nullable', 'string', 'max:20'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $generate->handle($request->user(), $data, $data['key']), 'ctr::ctr.ui.done_ok', route('ctr.index'));
    }

    public function show(Request $request, Contract $contract)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('CTR.view', $contract);
        $scoped = new SimulatedResource($contract->scopeAttributes());
        $status = $contract->getAttribute('status');
        $sees = $this->access->seesBody($user, $contract);

        return view('ctr::show', ['contract' => $contract, 'sees' => $sees,
            'missing' => MergeData::missing($contract->templateVersion->body, $contract->data),
            'canSubmit' => in_array($status, ['generated', 'returned'], true) && Gate::forUser($user)->allows('CTR.submit', $contract),
            'canDecide' => $status === 'in_review' && $sees && Gate::forUser($user)->allows('CTR.approve', $contract),
            'steps' => collect(ProgressContract::STEPS)->filter(fn (array $s) => in_array($status, $s[1], true) && Gate::forUser($user)->allows($s[0], $scoped))->keys(),
            'canDownload' => $sees && $contract->locked_at !== null && $status !== 'cancelled' && Gate::forUser($user)->allows('CTR.download', $contract)]);
    }

    public function submit(Request $request, Contract $contract, SubmitContract $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.submit', $contract);
        $key = $this->key($request);

        return $this->act(fn () => $submit->handle($request->user(), $contract, $key), 'ctr::ctr.ui.done_ok', route('ctr.show', $contract));
    }

    public function decide(Request $request, Contract $contract, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.approve', $contract);
        abort_unless($this->access->seesBody($request->user(), $contract), 403);

        return $this->decideSubject($request, Contract::class, $contract->id, $engine, route('ctr.show', $contract));
    }

    public function step(Request $request, Contract $contract, string $step, ProgressContract $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.view', $contract);
        $data = $request->validate(['signed_on' => ['nullable', 'string'], 'evidence' => ['nullable', 'file', 'max:5120'], 'reason' => ['nullable', 'string', 'max:500'], 'terminated_on' => ['nullable', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $contract, $step, $data, $data['key']), 'ctr::ctr.ui.done_ok', route('ctr.show', $contract));
    }

    public function download(Request $request, Contract $contract, string $format, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('CTR.download', $contract);
        abort_unless($this->access->seesBody($request->user(), $contract), 403);

        return $this->document($request, $contract, $format, $audit);
    }

    public function evidence(Request $request, Contract $contract, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('CTR.download', $contract);
        abort_unless($this->access->seesBody($request->user(), $contract), 403);
        abort_if($contract->evidence_path === null || ! Storage::disk('contract')->exists($contract->evidence_path), 404);
        $audit->record('contract.evidence.downloaded', actor: $request->user(), object: $contract, critical: true);

        return Storage::disk('contract')->download($contract->evidence_path, 'signed-'.$contract->id.'.'.pathinfo($contract->evidence_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    public function templates(Request $request)
    {
        $user = $request->user();
        $gate = Gate::forUser($user);

        return view('ctr::templates', ['templates' => ContractTemplate::query()->with('versions')->orderBy('code')->get(),
            'canCreate' => $gate->allows('CTR.create', $this->access->company()), 'canUpdate' => $gate->allows('CTR.update', $this->access->company()),
            'canSubmit' => $gate->allows('CTR.submit', $this->access->company()), 'user' => $user]);
    }

    public function storeTemplate(Request $request, SaveContractTemplate $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.create', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string'], 'name' => ['required', 'string'], 'type' => ['required', 'string'], 'body' => ['required', 'string', 'max:50000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'ctr::ctr.ui.done_ok', route('ctr.templates'));
    }

    public function updateTemplate(Request $request, ContractTemplate $template, SaveContractTemplate $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.update', new SimulatedResource([]));
        $data = $request->validate(['body' => ['required', 'string', 'max:50000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $template, $data, $data['key']), 'ctr::ctr.ui.done_ok', route('ctr.templates'));
    }

    public function submitTemplate(Request $request, TemplateVersion $version, SubmitContractTemplate $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.submit', new SimulatedResource([]));
        $key = $this->key($request);

        return $this->act(fn () => $submit->handle($request->user(), $version, $key), 'ctr::ctr.ui.done_ok', route('ctr.templates'));
    }

    public function decideTemplate(Request $request, TemplateVersion $version, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CTR.approve', $version);

        return $this->decideSubject($request, TemplateVersion::class, $version->id, $engine, route('ctr.templates'));
    }

    private function decideSubject(Request $request, string $type, int $id, ApprovalEngine $engine, string $to): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $approval = ApprovalRequest::query()->where('subject_type', $type)->where('subject_id', $id)->where('status', 'in_review')->firstOrFail();

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'ctr.decide.'.$data['key']), 'ctr::ctr.ui.done_ok', $to);
    }

    private function key(Request $request): string
    {
        return $request->validate(['key' => ['required', 'string', 'max:100']])['key'];
    }
}
