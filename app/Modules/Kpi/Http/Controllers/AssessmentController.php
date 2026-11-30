<?php

namespace App\Modules\Kpi\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CalculateKpi;
use App\Modules\Kpi\Actions\CancelKpiAssessment;
use App\Modules\Kpi\Actions\ChangeKpiTarget;
use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\Actions\ReviewKpi;
use App\Modules\Kpi\Actions\SaveKpiInput;
use App\Modules\Kpi\Actions\SubmitKpi;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiResult;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * UI-KPI-01 Management: daftar, penetapan target, rincian, hitung, ajukan, review. Dibatasi scope; perubahan lewat Action.
 * Penilaian milik sendiri: aktual dan skor tidak ditampilkan (terlihat setelah dipublikasikan di PER).
 */
class AssessmentController extends Controller
{
    use RespondsWithFeedback;

    private const EMPLOYEE_LIST = 100;

    public function __construct(private readonly KpiAccess $access, private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('KPI.view');
        $query = $request->query();
        $text = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $filters = [
            'period' => preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $text('period')) ? $text('period') : '',
            'status' => in_array($text('status'), KpiAssessment::STATUSES, true) ? $text('status') : '',
            'site' => (int) $text('site'), 'search' => $text('search'),
        ];
        $visible = fn () => $this->scope->requests(KpiAssessment::query(), $user, ['KPI.view']);
        $filtered = function (bool $withStatus = true) use ($visible, $filters) {
            $like = '%'.addcslashes($filters['search'], '%_\\').'%';

            return $visible()->when($filters['period'] !== '', fn ($q) => $q->where('period', $filters['period']))
                ->when($withStatus && $filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['site'] > 0, fn ($q) => $q->where('site_id', $filters['site']))
                ->when($filters['search'] !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like))->select('id')));
        };
        $rows = $filtered()->with(['employee', 'site', 'templateVersion'])->orderByDesc('period')->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($query);
        // Skor hanya dari perhitungan yang masih berlaku (bukan yang usang), dan bukan milik pembaca sendiri.
        $totals = KpiResult::query()->whereIn('assessment_id', $rows->getCollection()->modelKeys())->get()->keyBy(fn (KpiResult $r) => $r->assessment_id.':'.$r->revision);

        return view('kpi::index', [
            'filters' => $filters, 'rows' => $rows, 'totals' => $totals,
            'counts' => $filtered(false)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'sites' => Site::query()->whereIn('id', $visible()->whereNotNull('site_id')->select('site_id'))->orderBy('name')->pluck('name', 'id'),
            'canAssign' => Gate::forUser($user)->allows('KPI.assign'),
        ]);
    }

    public function assignForm(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('KPI.assign');
        $templates = KpiTemplate::query()->where('status', 'active')->orderBy('code')->get();
        $template = $templates->firstWhere('id', (int) $request->query('template', old('template_id')));
        $period = (string) $request->query('period', old('period', ''));
        $period = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period) ? $period : substr(BusinessDate::today(), 0, 7);
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $employees = $this->scope->employees($user, ['KPI.assign'])
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->getKey()))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)))
            ->orderBy('full_name')->orderBy('id')->limit(self::EMPLOYEE_LIST + 1)->get();

        return view('kpi::assign', [
            'templates' => $templates, 'template' => $template, 'version' => $template?->activeVersion()?->load('indicators'), 'period' => $period, 'search' => $search,
            'employees' => $employees->take(self::EMPLOYEE_LIST), 'more' => $employees->count() > self::EMPLOYEE_LIST, 'limit' => self::EMPLOYEE_LIST,
            'taken' => KpiAssessment::query()->where('period', $period)->where('status', '!=', 'cancelled')->whereIn('employee_id', $employees->modelKeys())->pluck('employee_id')->flip(),
        ]);
    }

    public function assign(Request $request, AssignKpi $assign): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('KPI.assign');
        $data = $request->validate(['template_id' => ['required', 'integer'], 'period' => ['required', 'string', 'max:7'], 'effective_from' => ['nullable', 'string', 'max:10'],
            'employee_ids' => ['required', 'array', 'max:'.AssignKpi::MAX_EMPLOYEES], 'employee_ids.*' => ['integer'], 'targets' => ['required', 'array'], 'targets.*' => ['nullable', 'string', 'max:20'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $assign->handle($request->user(), $data, $data['key']), 'kpi::kpi.ui.assigned_ok', route('kpi.index', ['period' => $data['period']]));
    }

    public function show(Request $request, KpiAssessment $assessment, KpiCalculator $calculator)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('KPI.view', $assessment);
        $assessment->load(['employee', 'site', 'project', 'template', 'templateVersion.indicators', 'targets', 'inputs', 'results']);
        $own = $assessment->employee->user_id === $user->id;
        $status = $assessment->getAttribute('status');
        $latest = $assessment->results->last();
        $shown = $own ? null : ($assessment->results->firstWhere('revision', (int) $request->query('revision')) ?? $latest);
        $editable = ! $own && in_array($status, KpiAssessment::EDITABLE, true);
        $allows = fn (string $permission) => Gate::forUser($user)->allows($permission, $assessment);
        // Peninjau tidak boleh pengaju, dan tidak boleh ikut mengisi hasil yang diajukan.
        $contributed = $latest !== null && ($assessment->last_edited_by === $user->id
            || collect($latest->lines)->contains(fn (array $line) => in_array($user->id, [$line['target_by'] ?? null, $line['manual']['by'] ?? null, $line['override']['by'] ?? null], true)));
        $reviewer = $status === 'in_review' && ! $own && $allows('KPI.review');
        $changed = false;

        if ($status === 'in_review' && ! $own && $latest !== null) {
            $fresh = $calculator->build($assessment);
            $changed = KpiCalculator::fingerprint($fresh['lines'], $fresh['total']) !== KpiCalculator::fingerprint($latest->lines, $latest->total);
        }

        return view('kpi::show', [
            'assessment' => $assessment, 'own' => $own, 'shown' => $shown, 'latest' => $latest, 'targets' => $assessment->effectiveTargets(),
            'inputs' => $assessment->inputs->keyBy(fn ($i) => $i->indicator_id.':'.$i->kind),
            'version' => $this->access->version($assessment), 'changed' => $changed,
            'canAssign' => $editable && $allows('KPI.assign'), 'canCalculate' => $editable && $allows('KPI.calculate'),
            'canSubmit' => $editable && $status === 'calculated' && $allows('KPI.submit'),
            'canReview' => $reviewer && ! $contributed, 'blockedReview' => $reviewer && $contributed,
            'canReopen' => ! $own && $status === 'final' && $allows('KPI.calculate'),
            'canCancel' => $editable && $allows('KPI.assign') && ! $assessment->results->contains('status', 'final'),
            'deciders' => User::withTrashed()->whereIn('id', $assessment->results->pluck('decided_by')->filter())->pluck('name', 'id'),
        ]);
    }

    public function changeTarget(Request $request, KpiAssessment $assessment, KpiIndicator $indicator, ChangeKpiTarget $change): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('KPI.assign', $assessment);
        abort_if($indicator->version_id !== $assessment->template_version_id, 404);
        $data = $request->validate(['value' => ['required', 'string', 'max:20'], 'effective_from' => ['required', 'string', 'max:10'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $change->handle($request->user(), $assessment, $indicator, $data, $data['key'], $version), 'kpi::kpi.ui.target_saved', route('kpi.show', $assessment));
    }

    public function saveInput(Request $request, KpiAssessment $assessment, KpiIndicator $indicator, SaveKpiInput $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('KPI.calculate', $assessment);
        abort_if($indicator->version_id !== $assessment->template_version_id, 404);
        $data = $request->validate(['kind' => ['required', 'in:actual,override'], 'value' => ['nullable', 'string', 'max:20'], 'note' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $assessment, $indicator, $data, $data['key'], $version), 'kpi::kpi.ui.input_saved', route('kpi.show', $assessment));
    }

    public function calculate(Request $request, KpiAssessment $assessment, CalculateKpi $calculate): RedirectResponse
    {
        return $this->simple($request, $assessment, 'KPI.calculate', fn (string $key, string $version) => $calculate->handle($request->user(), $assessment, $key, $version), 'calculated_ok');
    }

    public function submit(Request $request, KpiAssessment $assessment, SubmitKpi $submit): RedirectResponse
    {
        return $this->simple($request, $assessment, 'KPI.submit', fn (string $key, string $version) => $submit->handle($request->user(), $assessment, $key, $version), 'submitted_ok');
    }

    public function review(Request $request, KpiAssessment $assessment, ReviewKpi $review): RedirectResponse
    {
        // Dialog kembalikan mengirim alasannya sebagai `reason`.
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:500'], 'reason' => ['nullable', 'string', 'max:500']]);

        return $this->simple($request, $assessment, 'KPI.review', fn (string $key, string $version) => $review->handle($request->user(), $assessment, $data['decision'], $data['note'] ?? $data['reason'] ?? null, $key, $version), 'reviewed_ok');
    }

    public function reopen(Request $request, KpiAssessment $assessment, ReopenKpi $reopen): RedirectResponse
    {
        return $this->simple($request, $assessment, 'KPI.calculate', fn (string $key, string $version) => $reopen->handle($request->user(), $assessment, $request->string('reason')->toString(), $key, $version), 'reopened_ok');
    }

    public function cancel(Request $request, KpiAssessment $assessment, CancelKpiAssessment $cancel): RedirectResponse
    {
        return $this->simple($request, $assessment, 'KPI.assign', fn (string $key, string $version) => $cancel->handle($request->user(), $assessment, $request->string('reason')->toString(), $key, $version), 'cancelled_ok');
    }

    /** Aksi atas satu penilaian: izin + scope (404) diperiksa dulu, lalu kunci idempotensi dan versi. */
    private function simple(Request $request, KpiAssessment $assessment, string $permission, \Closure $run, string $success): RedirectResponse
    {
        Gate::forUser($request->user())->authorize($permission, $assessment);
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $run($key, $version), 'kpi::kpi.ui.'.$success, route('kpi.show', $assessment));
    }
}
