<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Performance\Actions\CreateReviews;
use App\Modules\Performance\Actions\DecideReview;
use App\Modules\Performance\Actions\PublishReview;
use App\Modules\Performance\Actions\ReviseReview;
use App\Modules\Performance\Actions\SaveAssessment;
use App\Modules\Performance\Actions\SubmitReview;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\ReviewVersion;
use App\Modules\Performance\ReviewAccess;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * UI-PER-01 Management: daftar, pembuatan dari KPI Final, review, persetujuan, publikasi, revisi. Dibatasi scope; perubahan lewat Action.
 * Penilaian milik sendiri tidak ditampilkan isinya.
 */
class ReviewController extends Controller
{
    use RespondsWithFeedback;

    private const LINK_MINUTES = 5;

    public function __construct(private readonly ReviewAccess $access, private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PER.view');
        $query = $request->query();
        $text = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $filters = [
            'period' => preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $text('period')) ? $text('period') : '',
            'status' => in_array($text('status'), PerformanceReview::STATUSES, true) ? $text('status') : '',
            'site' => (int) $text('site'), 'search' => $text('search'),
        ];
        $visible = fn () => $this->scope->requests(PerformanceReview::query(), $user, ['PER.view']);
        $filtered = function (bool $withStatus = true) use ($visible, $filters) {
            $like = '%'.addcslashes($filters['search'], '%_\\').'%';

            return $visible()->when($filters['period'] !== '', fn ($q) => $q->where('period', $filters['period']))
                ->when($withStatus && $filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['site'] > 0, fn ($q) => $q->where('site_id', $filters['site']))
                ->when($filters['search'] !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like))->select('id')));
        };
        $rows = $filtered()->with(['employee', 'site'])->orderByDesc('period')->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($query);

        return view('per::index', [
            'filters' => $filters, 'rows' => $rows,
            'versions' => ReviewVersion::query()->whereIn('review_id', $rows->getCollection()->modelKeys())->get()->keyBy(fn (ReviewVersion $v) => $v->review_id.':'.$v->revision),
            'counts' => $filtered(false)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'sites' => Site::query()->whereIn('id', $visible()->whereNotNull('site_id')->select('site_id'))->orderBy('name')->pluck('name', 'id'),
            'canCreate' => Gate::forUser($user)->allows('PER.assign'),
        ]);
    }

    public function createForm(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PER.assign');
        $period = (string) $request->query('period', '');
        $period = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period) ? $period : BusinessDate::now()->startOfMonth()->subMonth()->format('Y-m');
        $rows = $this->scope->requests(KpiAssessment::query(), $user, ['PER.assign'])->where('status', 'final')->where('period', $period)
            ->whereNotIn('employee_id', PerformanceReview::query()->where('period', $period)->select('employee_id'))
            ->whereIn('employee_id', Employee::query()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->getKey()))->select('id'))
            ->with(['employee', 'site'])->orderBy('id')->limit(CreateReviews::MAX)->get();

        return view('per::create', ['period' => $period, 'rows' => $rows]);
    }

    public function store(Request $request, CreateReviews $create): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PER.assign');
        $data = $request->validate(['assessment_ids' => ['required', 'array', 'max:'.CreateReviews::MAX], 'assessment_ids.*' => ['integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $create->handle($request->user(), $data, $data['key']), 'per::per.ui.created_ok', route('per.index'));
    }

    public function show(Request $request, PerformanceReview $review, Parameters $parameters)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PER.view', $review);
        $review->load(['employee', 'site', 'project']);
        $own = $review->employee->user_id === $user->id;
        $status = $review->getAttribute('status');
        $versions = $review->versions()->get();
        $current = $versions->firstWhere('revision', $review->revision);
        $shown = $own ? null : ($versions->firstWhere('revision', (int) $request->query('revision')) ?? $current);
        $allows = fn (string $permission) => ! $own && Gate::forUser($user)->allows($permission, $review);
        $stale = ! $own && $this->access->kpiStale($review, $current);
        // Penyetuju bukan penyusun dan bukan pengaju permintaan.
        $contributed = in_array($user->id, $current->contributors ?? [], true)
            || ApprovalRequest::query()->where('subject_type', PerformanceReview::class)->where('subject_id', $review->id)->where('status', 'in_review')->where('requester_id', $user->id)->exists();
        $decider = $status === 'reviewed' && $allows('PER.approve');
        $users = User::withTrashed()->whereIn('id', $versions->flatMap(fn (ReviewVersion $v) => [$v->reviewed_by, $v->decided_by, $v->published_by])->merge($shown?->privateNotes()->pluck('author_id') ?? [])->filter()->unique())->pluck('name', 'id');

        return view('per::show', [
            'review' => $review, 'own' => $own, 'versions' => $versions, 'current' => $current, 'shown' => $shown, 'stale' => $stale, 'users' => $users,
            'version' => $this->access->version($review),
            'notes' => $shown === null ? collect() : $this->access->visibleNotes($user, $review, $shown),
            'myNote' => $current->privateNotes()->where('author_id', $user->id)->value('note'),
            'evidence' => $shown !== null && $this->access->seesEvidence($user, $review, $shown)
                ? URL::temporarySignedRoute('per.evidence', now()->addMinutes(self::LINK_MINUTES), ['review' => $review->id, 'version' => $shown->id]) : null,
            'maxScore' => (int) $parameters->get('per.manual_score_max', $review->period_start),
            'canSubmit' => $status === 'draft' && ! $stale && $allows('PER.submit'),
            'canAssess' => in_array($status, PerformanceReview::ASSESSABLE, true) && $shown?->revision === $review->revision && $allows('PER.review'),
            'canDecide' => $decider && ! $contributed, 'blockedDecide' => $decider && $contributed,
            'canPublish' => $status === 'approved' && ! $stale && $allows('PER.publish'),
            'canRevise' => $allows('PER.assign') && $status !== 'reviewed' && (in_array($status, ['approved', 'published'], true) || $stale),
        ]);
    }

    public function submit(Request $request, PerformanceReview $review, SubmitReview $submit): RedirectResponse
    {
        return $this->simple($request, $review, 'PER.submit', fn (string $key, string $version) => $submit->handle($request->user(), $review, $key, $version), 'submitted_ok');
    }

    public function assess(Request $request, PerformanceReview $review, SaveAssessment $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PER.review', $review);
        $data = $request->validate(['manual_score' => ['nullable', 'string', 'max:10'], 'manual_reason' => ['nullable', 'string', 'max:1000'], 'feedback' => ['nullable', 'string', 'max:3000'],
            'improvement_plan' => ['nullable', 'string', 'max:3000'], 'private_note' => ['nullable', 'string', 'max:3000'], 'evidence' => ['nullable', 'file', 'max:5120'],
            'intent' => ['required', 'in:save,send'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);
        $send = $data['intent'] === 'send';

        return $this->act(fn () => $save->handle($request->user(), $review, $data, $send, $data['key'], $version), $send ? 'per::per.ui.sent_ok' : 'per::per.ui.saved_ok', route('per.show', $review));
    }

    public function decide(Request $request, PerformanceReview $review, DecideReview $decide): RedirectResponse
    {
        // Dialog kembalikan mengirim alasannya sebagai `reason`.
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:500'], 'reason' => ['nullable', 'string', 'max:500']]);

        return $this->simple($request, $review, 'PER.approve', fn (string $key, string $version) => $decide->handle($request->user(), $review, $data['decision'], $data['note'] ?? $data['reason'] ?? null, $key, $version), 'decided_ok');
    }

    public function publish(Request $request, PerformanceReview $review, PublishReview $publish): RedirectResponse
    {
        return $this->simple($request, $review, 'PER.publish', fn (string $key, string $version) => $publish->handle($request->user(), $review, $key, $version), 'published_ok');
    }

    public function revise(Request $request, PerformanceReview $review, ReviseReview $revise): RedirectResponse
    {
        return $this->simple($request, $review, 'PER.assign', fn (string $key, string $version) => $revise->handle($request->user(), $review, $request->string('reason')->toString(), $key, $version), 'revised_ok');
    }

    public function evidence(Request $request, PerformanceReview $review, ReviewVersion $version, AuditLogger $audit)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PER.view', $review);
        abort_if($version->review_id !== $review->id || $review->employee->user_id === $user->id, 404);
        abort_unless($this->access->seesEvidence($user, $review, $version), 403);
        abort_unless(Storage::disk('performance')->exists($version->evidence_path), 404);
        $audit->record('performance.evidence.viewed', actor: $user, object: $review, critical: true, version: $version->revision);

        return Storage::disk('performance')->response($version->evidence_path, $review->number().'.'.pathinfo($version->evidence_path, PATHINFO_EXTENSION),
            ['Content-Type' => $version->evidence_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], $version->evidence_mime === 'application/pdf' ? 'attachment' : 'inline');
    }

    /** Aksi atas satu penilaian: izin + scope (404) diperiksa dulu, lalu kunci idempotensi dan versi. */
    private function simple(Request $request, PerformanceReview $review, string $permission, Closure $run, string $success): RedirectResponse
    {
        Gate::forUser($request->user())->authorize($permission, $review);
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $run($key, $version), 'per::per.ui.'.$success, route('per.show', $review));
    }
}
