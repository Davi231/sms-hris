<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\PositionNames;
use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\DecideVacancy;
use App\Modules\Recruitment\Actions\SaveVacancy;
use App\Modules\Recruitment\Actions\SubmitVacancy;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyAccess;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: daftar, buat dari permintaan tenaga, rincian, pengesahan, penutupan. Dibatasi scope; perubahan lewat Action. */
class VacancyController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly VacancyAccess $access, private readonly PositionNames $positions) {}

    public function index(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ATS.view');
        $status = in_array($request->query('status'), Vacancy::STATUSES, true) ? $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->access->vacancies($user, ['ATS.view'])->with(['project', 'site'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('location', 'like', $like)))
            ->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('ats::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'canCreate' => Gate::forUser($user)->allows('ATS.create'),
            'positions' => $this->positions->for($rows->pluck('position_id')->unique()->values()->all())]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ATS.create');
        $requests = $this->access->requests($user, ['ATS.create'])->with(['project', 'site'])->orderBy('target_date')->get()
            ->map(fn ($r) => ['request' => $r, 'remaining' => $this->access->remaining($r)])->filter(fn (array $row) => $row['remaining'] > 0)->values();

        return view('ats::create', ['requests' => $requests, 'today' => BusinessDate::today(),
            'positions' => $this->positions->for($requests->pluck('request.position_id')->unique()->values()->all())]);
    }

    public function store(Request $request, SaveVacancy $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.create');
        $data = $this->data($request, ['manpower_request_id' => ['required', 'integer']]);
        $made = null;
        $response = $this->act(function () use ($save, $request, $data, &$made) {
            return $made = $save->handle($request->user(), null, $data, $data['key']);
        }, 'ats::ats.ui.saved_ok', route('ats.index'));

        return $made ? $response->setTargetUrl(route('ats.show', $made)) : $response;
    }

    public function show(Request $request, Vacancy $vacancy)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ATS.view', $vacancy);
        $vacancy->load(['project', 'site', 'manpowerRequest']);
        $editable = in_array($vacancy->getAttribute('status'), Vacancy::EDITABLE, true);
        $gate = Gate::forUser($user);

        return view('ats::show', [
            'vacancy' => $vacancy, 'position' => $this->positions->for([$vacancy->position_id])->get($vacancy->position_id), 'version' => RecordVersion::of($vacancy->withoutRelations()),
            'remaining' => $this->access->remaining($vacancy->manpowerRequest, $vacancy->id),
            'canEdit' => $editable && $gate->allows('ATS.update', $vacancy), 'canSubmit' => $editable && $gate->allows('ATS.submit', $vacancy),
            'canDecide' => $vacancy->getAttribute('status') === 'in_review' && $gate->allows('ATS.approve', $vacancy),
            'canClose' => ($editable || $vacancy->getAttribute('status') === 'published') && ($gate->allows('ATS.update', $vacancy) || $gate->allows('ATS.approve')),
            'seesApplicants' => $gate->allows('CAR.view', $vacancy),
        ]);
    }

    public function update(Request $request, Vacancy $vacancy, SaveVacancy $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.update', $vacancy);
        $data = $this->data($request);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $vacancy, $data, $data['key'], $version), 'ats::ats.ui.saved_ok', route('ats.show', $vacancy));
    }

    public function submit(Request $request, Vacancy $vacancy, SubmitVacancy $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.submit', $vacancy);
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $submit->handle($request->user(), $vacancy, $key, $version), 'ats::ats.ui.submitted_ok', route('ats.show', $vacancy));
    }

    public function decide(Request $request, Vacancy $vacancy, DecideVacancy $decide): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.approve', $vacancy);
        // Dialog kembalikan dan tolak mengirim alasannya sebagai `reason`.
        $data = $request->validate(['decision' => ['required', 'in:approve,return,reject'], 'note' => ['nullable', 'string', 'max:500'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $decide->handle($request->user(), $vacancy, $data['decision'], $data['note'] ?? $data['reason'] ?? null, $data['key'], $version), 'ats::ats.ui.decided_ok', route('ats.show', $vacancy));
    }

    public function close(Request $request, Vacancy $vacancy, CloseVacancy $close): RedirectResponse
    {
        $close->authorize($request->user(), $vacancy);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $close->handle($request->user(), $vacancy, $data['reason'], $data['key'], $version), 'ats::ats.ui.closed_ok', route('ats.show', $vacancy));
    }

    /** @param array<string, list<string>> $extra @return array<string, mixed> */
    private function data(Request $request, array $extra = []): array
    {
        return $request->validate($extra + ['title' => ['required', 'string', 'max:150'], 'location' => ['required', 'string', 'max:150'], 'description' => ['required', 'string', 'max:5000'],
            'requirements' => ['required', 'string', 'max:5000'], 'quantity' => ['required', 'integer'], 'opens_on' => ['required', 'string', 'max:10'], 'closes_on' => ['required', 'string', 'max:10'], 'key' => ['required', 'string', 'max:100']]);
    }
}
