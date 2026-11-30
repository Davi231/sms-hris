<?php

namespace App\Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\PositionNames;
use App\Modules\Config\Parameters;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Training\Actions\AssignParticipants;
use App\Modules\Training\Actions\IssueCertificate;
use App\Modules\Training\Actions\RecordCompletion;
use App\Modules\Training\Actions\SaveCourse;
use App\Modules\Training\Actions\ScheduleSession;
use App\Modules\Training\Models\Certificate;
use App\Modules\Training\Models\Course;
use App\Modules\Training\Models\Participant;
use App\Modules\Training\Models\Session;
use App\Modules\Training\TrainingReadiness;
use App\Support\Audit\AuditLogger;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: pelatihan, jadwal, peserta, hasil, sertifikat, dan kesiapan kerja. Data peserta dibatasi scope. */
class TrainingController extends Controller
{
    use RespondsWithFeedback, ServesCertificates;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $sessions = Session::query()->with('course')->withCount(['participants' => fn ($q) => $q->whereIn('employee_id', $this->scope->employees($user, ['TRN.view'])->select('employees.id'))])->orderByDesc('starts_on')->paginate(20);

        return view('trn::index', ['sessions' => $sessions, 'courses' => Course::query()->where('status', 'active')->orderBy('code')->get(), 'canManage' => Gate::forUser($user)->allows('TRN.manage'),
            'canCatalog' => Gate::forUser($user)->allows('TRN.manage', new SimulatedResource([]))]);
    }

    public function show(Request $request, Session $session)
    {
        $user = $request->user();
        $participants = $session->participants()->whereIn('employee_id', $this->scope->employees($user, ['TRN.view'])->select('employees.id'))->with('employee')->get();

        return view('trn::show', ['session' => $session->load('course'), 'participants' => $participants, 'canManage' => Gate::forUser($user)->allows('TRN.manage')]);
    }

    public function certificates(Request $request)
    {
        $user = $request->user();

        return view('trn::certificates', ['rows' => Certificate::query()->whereIn('employee_id', $this->scope->employees($user, ['TRN.view'])->select('employees.id'))->with(['employee', 'course'])->orderByDesc('id')->paginate(20),
            'days' => (int) app(Parameters::class)->get('trn.expiry_reminder_days'), 'courses' => Course::query()->orderBy('code')->get(), 'canManage' => Gate::forUser($user)->allows('TRN.manage'), 'canDownload' => Gate::forUser($user)->allows('TRN.download')]);
    }

    public function readiness(Request $request, TrainingReadiness $readiness)
    {
        $employees = $this->scope->employees($request->user(), ['TRN.view'])->where('employees.status', 'active')->orderBy('full_name')->limit(500)->get();

        return view('trn::readiness', ['lines' => $readiness->lines($employees)]);
    }

    public function courses(Request $request, PositionNames $names)
    {
        Gate::forUser($request->user())->authorize('TRN.manage', new SimulatedResource([]));

        return view('trn::courses', ['courses' => Course::query()->orderBy('code')->get()->each(fn ($c) => $c->setAttribute('record_version', RecordVersion::of($c))), 'positions' => $names->for(OrgPosition::query()->pluck('id')->all())]);
    }

    public function storeCourse(Request $request, SaveCourse $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('TRN.manage', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], ...$this->courseRules()]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'trn::trn.ui.done_ok', route('trn.courses'));
    }

    public function updateCourse(Request $request, Course $course, SaveCourse $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('TRN.manage', new SimulatedResource([]));
        $data = $request->validate($this->courseRules());
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key'], $course, $version), 'trn::trn.ui.done_ok', route('trn.courses'));
    }

    public function storeSession(Request $request, ScheduleSession $schedule): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('TRN.manage', new SimulatedResource([]));
        $data = $request->validate(['course_id' => ['required', 'integer'], 'starts_on' => ['required', 'string'], 'ends_on' => ['required', 'string'], 'location' => ['nullable', 'string', 'max:150'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $schedule->handle($request->user(), $data, $data['key']), 'trn::trn.ui.done_ok', route('trn.index'));
    }

    public function assign(Request $request, Session $session, AssignParticipants $assign): RedirectResponse
    {
        $data = $request->validate(['employee_numbers' => ['required', 'string', 'max:5000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $assign->handle($request->user(), $session, $data['employee_numbers'], $data['key']), 'trn::trn.ui.done_ok');
    }

    public function result(Request $request, Session $session, Participant $participant, RecordCompletion $record): RedirectResponse
    {
        abort_unless($participant->session_id === (int) $session->id, 404);
        $data = $request->validate(['status' => ['required', 'string'], 'score' => ['nullable', 'string', 'max:20'], 'completed_on' => ['nullable', 'string'], 'evidence' => ['nullable', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $record->handle($request->user(), $participant, $data, $data['key']), 'trn::trn.ui.done_ok');
    }

    public function storeCertificate(Request $request, IssueCertificate $issue): RedirectResponse
    {
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], 'course_id' => ['required', 'integer'], 'number' => ['required', 'string', 'max:80'], 'issued_on' => ['required', 'string'], 'expires_on' => ['nullable', 'string'], 'file' => ['required', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $issue->handle($request->user(), $data, $data['key']), 'trn::trn.ui.done_ok', route('trn.certificates'));
    }

    public function download(Request $request, Certificate $certificate, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('TRN.download', $this->scope->subject($certificate->employee));

        return $this->serve($request->user(), $certificate, $audit);
    }

    /** @return array<string, list<string>> */
    private function courseRules(): array
    {
        return ['name' => ['required', 'string', 'max:150'], 'provider' => ['required', 'string', 'max:150'], 'valid_months' => ['nullable', 'string', 'max:4'], 'position_id' => ['nullable', 'integer'], 'status' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']];
    }
}
