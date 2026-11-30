<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Career\Models\Application;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Recruitment\Actions\HireCandidate;
use App\Modules\Recruitment\Actions\MoveCandidate;
use App\Modules\Recruitment\Actions\RecordInterview;
use App\Modules\Recruitment\Actions\RejectCandidate;
use App\Modules\Recruitment\Actions\ReopenCandidate;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Actions\SaveOffer;
use App\Modules\Recruitment\Actions\SaveStages;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitOffer;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Candidacy;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Stage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** UI-ATS-01: kandidat, tahap, wawancara, penawaran, perekrutan. Dibatasi scope lowongan; perubahan lewat Action. */
class PipelineController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly Candidacies $candidacies) {}

    public function candidates(Request $request, Vacancy $vacancy)
    {
        Gate::forUser($request->user())->authorize('ATS.view', $vacancy);
        $stage = is_string($request->query('stage')) ? $request->query('stage') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $rows = Application::query()->where('vacancy_id', $vacancy->id)->orderByDesc('submitted_at')->orderByDesc('id')->get();
        $states = Candidacy::query()->where('vacancy_id', $vacancy->id)->get()->keyBy('application_id');
        $filtered = $rows->filter(function (Application $a) use ($states, $stage, $search) {
            $state = $states->get($a->id);

            if ($stage === 'new' && $state?->stage_id !== null) {
                return false;
            }

            if (in_array($stage, ['rejected', 'hired'], true) && $state?->outcome !== $stage) {
                return false;
            }

            if (ctype_digit($stage) && $state?->stage_id !== (int) $stage) {
                return false;
            }

            return $search === '' || str_contains(mb_strtolower(implode(' ', array_filter($a->snapshot, 'is_string'))), mb_strtolower($search));
        })->values();

        return view('ats::candidates', ['vacancy' => $vacancy, 'rows' => $filtered, 'states' => $states, 'stage' => $stage, 'search' => $search, 'stages' => $this->candidacies->stages($vacancy)]);
    }

    public function candidate(Request $request, Application $application)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ATS.view', $application);
        $vacancy = $application->vacancy;
        $candidacy = $this->candidacies->find($application)?->load(['interviews', 'offers', 'events', 'employee']);
        $allows = fn (string $permission) => Gate::forUser($user)->allows($permission, $application);
        $running = $application->getAttribute('status') !== 'withdrawn' && $candidacy?->outcome === null;
        $offer = $candidacy?->offers->first(fn (Offer $o) => in_array($o->status(), Offer::OPEN, true));

        return view('ats::candidate', [
            'application' => $application, 'vacancy' => $vacancy, 'candidacy' => $candidacy, 'offer' => $offer, 'running' => $running,
            'stages' => $this->candidacies->stages($vacancy), 'actors' => User::withTrashed()->whereIn('id', $candidacy?->events->pluck('actor_id') ?? [])->pluck('name', 'id'),
            'canScreen' => $allows('ATS.screen'), 'canSchedule' => $running && $allows('ATS.schedule'), 'canOffer' => $running && $allows('ATS.create'),
            'canSubmitOffer' => $offer && in_array($offer->status(), ['draft', 'returned'], true) && Gate::forUser($user)->allows('ATS.submit', $offer),
            'canDecideOffer' => $offer && $offer->status() === 'in_review' && Gate::forUser($user)->allows('ATS.approve', $offer),
            'canRespond' => $offer && $offer->status() === 'offered' && ! $offer->expired() && $allows('ATS.update'),
            'canHire' => $running && $offer?->status() === 'accepted' && $allows('ATS.approve'),
            'canDownload' => $allows('CAR.download'),
        ]);
    }

    public function cv(Request $request, Application $application, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('CAR.download', $application);
        abort_unless(Storage::disk('career')->exists($application->cv_path), 404);
        $audit->record('career.cv.downloaded', actor: $request->user(), object: $application, critical: true);

        return Storage::disk('career')->download($application->cv_path, $application->cv_name, ['Content-Type' => $application->cv_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function move(Request $request, Application $application, MoveCandidate $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.screen', fn (string $key) => $action->handle($request->user(), $application, (int) $request->input('stage_id'), $request->input('reason'), $key));
    }

    public function reject(Request $request, Application $application, RejectCandidate $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.screen', fn (string $key) => $action->handle($request->user(), $application, $request->input('reason'), $key));
    }

    public function reopen(Request $request, Application $application, ReopenCandidate $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.screen', fn (string $key) => $action->handle($request->user(), $application, $request->input('reason'), $key));
    }

    public function schedule(Request $request, Application $application, ScheduleInterview $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.schedule', fn (string $key) => $action->handle($request->user(), $application, $request->only(['scheduled_at', 'place', 'interviewer']), $key));
    }

    public function record(Request $request, Interview $interview, RecordInterview $action): RedirectResponse
    {
        $application = $interview->candidacy->application;

        return $this->run($request, $application, 'ATS.schedule', fn (string $key) => $action->handle($request->user(), $interview, (string) $request->input('status'), $request->input('result'), $key));
    }

    public function offer(Request $request, Application $application, SaveOffer $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.create', fn (string $key) => $action->handle($request->user(), $application, $request->only(['position_title', 'start_date', 'expires_on', 'note']), $key));
    }

    public function submitOffer(Request $request, Offer $offer, SubmitOffer $action): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.submit', $offer);

        return $this->run($request, $offer->candidacy->application, null, fn (string $key) => $action->handle($request->user(), $offer, $key));
    }

    public function decideOffer(Request $request, Offer $offer, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.approve', $offer);
        $decision = $request->validate(['decision' => ['required', 'in:approve,return,reject'], 'reason' => ['nullable', 'string', 'max:500']]);
        $approval = ApprovalRequest::query()->where('subject_type', Offer::class)->where('subject_id', $offer->id)->where('status', 'in_review')->firstOrFail();

        return $this->run($request, $offer->candidacy->application, null, fn (string $key) => $engine->decide($approval, $request->user(), $decision['decision'], $decision['reason'] ?? null, 'ats.offer.decide.'.$key));
    }

    public function respondOffer(Request $request, Offer $offer, RespondOffer $action): RedirectResponse
    {
        $application = $offer->candidacy->application;
        Gate::forUser($request->user())->authorize('ATS.update', $application);

        return $this->run($request, $application, null, fn (string $key) => $action->handle($request->user(), $offer, (string) $request->input('decision'), $request->input('note'), $key));
    }

    public function hire(Request $request, Application $application, HireCandidate $action): RedirectResponse
    {
        return $this->run($request, $application, 'ATS.approve', fn (string $key) => $action->handle($request->user(), $application, $request->only(['join_date', 'existing_number']), $key));
    }

    public function stages(Request $request)
    {
        Gate::forUser($request->user())->authorize('ATS.update', new SimulatedResource([]));
        $service = (int) $request->query('service', 0) ?: null;
        $rows = Stage::query()->where(fn ($q) => $service === null ? $q->whereNull('service_type_id') : $q->where('service_type_id', $service))->where('is_active', true)->orderBy('position')->pluck('name');

        return view('ats::stages', ['service' => $service, 'services' => ServiceType::query()->where('is_active', true)->orderBy('name')->get(), 'lines' => $rows->implode("\n")]);
    }

    public function saveStages(Request $request, SaveStages $action): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ATS.update', new SimulatedResource([]));
        $data = $request->validate(['service_type_id' => ['nullable', 'integer', 'exists:service_types,id'], 'stages' => ['required', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:100']]);
        $service = isset($data['service_type_id']) ? (int) $data['service_type_id'] : null;

        return $this->act(fn () => $action->handle($request->user(), $service, $data['stages'], $data['key']), 'ats::ats.ui.saved_ok', route('ats.stages', array_filter(['service' => $service])));
    }

    /** Izin + scope (404) diperiksa dulu, lalu kunci idempotensi. */
    private function run(Request $request, Application $application, ?string $permission, \Closure $callback): RedirectResponse
    {
        if ($permission !== null) {
            Gate::forUser($request->user())->authorize($permission, $application);
        }

        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];

        return $this->act(fn () => $callback($key), 'ats::ats.ui.done_ok', route('ats.candidate', $application));
    }
}
