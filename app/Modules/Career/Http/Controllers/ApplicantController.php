<?php

namespace App\Modules\Career\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Career\Actions\SaveProfile;
use App\Modules\Career\Actions\SubmitApplication;
use App\Modules\Career\Actions\WithdrawApplication;
use App\Modules\Career\CareerAccess;
use App\Modules\Career\Models\ApplicantProfile;
use App\Modules\Career\Models\Application;
use App\Modules\Config\Parameters;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\VacancyBoard;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Portal Career: profil, lamar, dan pelacakan milik sendiri (UX-08). Perubahan lewat Action. */
class ApplicantController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly CareerAccess $access, private readonly VacancyBoard $board) {}

    public function profile(Request $request)
    {
        $this->access->authorizeOwn($request->user());

        return view('car::profile', ['profile' => ApplicantProfile::query()->where('user_id', $request->user()->id)->first(), 'ready' => $this->access->readyProfile($request->user()) !== null, 'user' => $request->user()]);
    }

    public function saveProfile(Request $request, SaveProfile $save): RedirectResponse
    {
        $this->access->authorizeOwn($request->user());
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string', 'max:30'], 'city' => ['required', 'string', 'max:100'],
            'last_education' => ['required', 'string', 'max:150'], 'experience' => ['nullable', 'string', 'max:3000'], 'consent' => ['nullable'], 'back' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'car::car.ui.profile_saved', empty($data['back']) ? route('car.profile') : route('car.apply', (int) $data['back']));
    }

    public function applyForm(Request $request, Vacancy $vacancy, Parameters $parameters)
    {
        $this->access->authorizeOwn($request->user());
        // Yang belum pernah terbit tidak diakui ada.
        abort_if($vacancy->published_at === null, 404);

        return view('car::apply', [
            'job' => $this->board->summary($vacancy), 'ready' => $this->access->readyProfile($request->user()) !== null,
            'existing' => Application::query()->where('vacancy_id', $vacancy->id)->where('user_id', $request->user()->id)->where('status', '!=', 'withdrawn')->first(),
            'maxMb' => (int) ceil((int) $parameters->get('car.cv_max_kb') / 1024),
        ]);
    }

    public function apply(Request $request, Vacancy $vacancy, SubmitApplication $submit): RedirectResponse
    {
        $this->access->authorizeOwn($request->user());
        abort_if($vacancy->published_at === null, 404);
        $data = $request->validate(['cover_note' => ['nullable', 'string', 'max:2000'], 'cv' => ['required', 'file', 'max:20480'], 'key' => ['required', 'string', 'max:100']]);
        $made = null;
        $response = $this->act(function () use ($submit, $request, $vacancy, $data, &$made) {
            return $made = $submit->handle($request->user(), $vacancy, $data, $data['key']);
        }, 'car::car.ui.applied', route('car.applications'));

        return $made ? $response->setTargetUrl(route('car.applications.show', $made)) : $response;
    }

    public function index(Request $request)
    {
        $this->access->authorizeOwn($request->user(), 'CAR.track');

        return view('car::applications', ['rows' => Application::query()->where('user_id', $request->user()->id)->with('vacancy')->orderByDesc('submitted_at')->orderByDesc('id')->get()]);
    }

    public function show(Request $request, Application $application)
    {
        $this->own($request, $application, 'CAR.track');

        return view('car::application', ['application' => $application, 'job' => $this->board->summary($application->vacancy),
            'cv' => URL::temporarySignedRoute('car.cv', now()->addMinutes(5), ['application' => $application->id]),
            'canWithdraw' => in_array($application->getAttribute('status'), Application::WITHDRAWABLE, true)]);
    }

    public function withdraw(Request $request, Application $application, WithdrawApplication $withdraw): RedirectResponse
    {
        $this->own($request, $application, 'CAR.apply');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $withdraw->handle($request->user(), $application, $data['reason'] ?? null, $data['key']), 'car::car.ui.withdrawn', route('car.applications.show', $application));
    }

    public function respond(Request $request, Offer $offer, RespondOffer $respond): RedirectResponse
    {
        $application = $offer->candidacy->application;
        $this->own($request, $application, 'CAR.apply');
        $data = $request->validate(['decision' => ['required', 'in:accept,decline'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $respond->handle($request->user(), $offer, $data['decision'], null, $data['key']), 'car::car.ui.responded', route('car.applications.show', $application));
    }

    public function cv(Request $request, Application $application, AuditLogger $audit)
    {
        $this->own($request, $application, 'CAR.view');
        abort_unless(Storage::disk('career')->exists($application->cv_path), 404);
        $audit->record('career.cv.downloaded', actor: $request->user(), object: $application, critical: true);

        return Storage::disk('career')->download($application->cv_path, $application->cv_name, ['Content-Type' => $application->cv_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Milik orang lain sama dengan tidak ada (UAT-CAR). */
    private function own(Request $request, Application $application, string $permission): void
    {
        abort_if($application->user_id !== $request->user()->id, 404);
        $this->access->authorizeOwn($request->user(), $permission);
    }
}
