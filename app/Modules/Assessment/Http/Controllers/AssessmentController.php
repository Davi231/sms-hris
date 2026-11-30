<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\Actions\AssignAssessment;
use App\Modules\Assessment\Actions\DecideAssessment;
use App\Modules\Assessment\Actions\ReopenAssessment;
use App\Modules\Assessment\Actions\RetireAssessmentTemplate;
use App\Modules\Assessment\Actions\SaveAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentTemplate;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Penilaian kandidat: penilai hanya melihat yang ditugaskan; peninjau (ASM.approve/review) melihat dalam scope. */
class AssessmentController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request)
    {
        $user = $request->user();
        $rows = Assessment::query()->with(['application.vacancy', 'template', 'evaluator'])->orderByDesc('id')->get()->filter(fn (Assessment $a) => $this->canRead($user, $a))->values();

        return view('asm::index', ['rows' => $rows]);
    }

    public function show(Request $request, Assessment $assessment)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ASM.view', $assessment->application);
        abort_unless($this->canRead($user, $assessment), 404);
        $status = $assessment->getAttribute('status');

        return view('asm::show', ['assessment' => $assessment, 'criteria' => $assessment->template->criteria($assessment->template_version)->get(),
            'canScore' => $assessment->evaluator_id === $user->id && in_array($status, Assessment::EDITABLE, true) && Gate::forUser($user)->allows('ASM.submit', $assessment->application),
            'canDecide' => $status === 'submitted' && $assessment->evaluator_id !== $user->id && Gate::forUser($user)->allows('ASM.approve', $assessment),
            'canReopen' => $status === 'final' && Gate::forUser($user)->allows('ASM.review', new SimulatedResource($assessment->scopeAttributes()))]);
    }

    public function compare(Request $request, Vacancy $vacancy)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ASM.view', $vacancy);
        // Perbandingan hanya untuk peninjau: penilai tidak melihat nilai kandidat yang tidak ditugaskan kepadanya.
        abort_unless(Gate::forUser($user)->allows('ASM.approve') || Gate::forUser($user)->allows('ASM.review'), 403);
        $rows = Assessment::query()->where('status', 'final')->whereIn('application_id', Application::query()->where('vacancy_id', $vacancy->id)->select('id'))->with(['application', 'template', 'evaluator'])->get()
            ->groupBy('template_id');

        return view('asm::compare', ['vacancy' => $vacancy, 'groups' => $rows]);
    }

    public function templates(Request $request)
    {
        Gate::forUser($request->user())->authorize('ASM.view');

        return view('asm::templates', ['templates' => AssessmentTemplate::query()->orderBy('code')->get(),
            'canCreate' => Gate::allows('ASM.create', new SimulatedResource([])), 'canUpdate' => Gate::allows('ASM.update', new SimulatedResource([]))]);
    }

    public function storeTemplate(Request $request, SaveAssessmentTemplate $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.create', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string'], 'name' => ['required', 'string'], 'criteria' => ['required', 'string', 'max:4000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'asm::asm.ui.done_ok', route('asm.templates'));
    }

    public function updateTemplate(Request $request, AssessmentTemplate $template, SaveAssessmentTemplate $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.update', new SimulatedResource([]));
        $data = $request->validate(['name' => ['required', 'string'], 'criteria' => ['required', 'string', 'max:4000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $template, $data, $data['key']), 'asm::asm.ui.done_ok', route('asm.templates'));
    }

    public function retireTemplate(Request $request, AssessmentTemplate $template, RetireAssessmentTemplate $retire): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.update', new SimulatedResource([]));
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];

        return $this->act(fn () => $retire->handle($request->user(), $template, $key), 'asm::asm.ui.done_ok', route('asm.templates'));
    }

    public function assign(Request $request, Application $application, AssignAssessment $assign): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.create', $application);
        $data = $request->validate(['template_id' => ['required', 'integer'], 'evaluator' => ['required', 'string', 'max:150'], 'key' => ['required', 'string', 'max:100']]);
        $evaluator = User::query()->where('username', $data['evaluator'])->orWhere('email', $data['evaluator'])->first() ?? new User;

        return $this->act(fn () => $assign->handle($request->user(), $application, AssessmentTemplate::query()->findOrFail($data['template_id']), $evaluator, $data['key']), 'asm::asm.ui.done_ok', route('ats.candidate', $application));
    }

    public function save(Request $request, Assessment $assessment, SaveAssessment $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.submit', $assessment->application);
        abort_if($assessment->evaluator_id !== $request->user()->id, 404);
        $data = $request->validate(['scores' => ['nullable', 'array'], 'summary' => ['nullable', 'string', 'max:2000'], 'intent' => ['required', 'in:save,send'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $assessment, $data['scores'] ?? [], $data['summary'] ?? null, $data['intent'] === 'send', $data['key']), 'asm::asm.ui.done_ok', route('asm.show', $assessment));
    }

    public function decide(Request $request, Assessment $assessment, DecideAssessment $decide): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.approve', $assessment);
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'recommendation' => ['nullable', 'string'], 'note' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $decide->handle($request->user(), $assessment, $data['decision'], $data['recommendation'] ?? null, $data['note'], $data['key']), 'asm::asm.ui.done_ok', route('asm.show', $assessment));
    }

    public function reopen(Request $request, Assessment $assessment, ReopenAssessment $reopen): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ASM.review', new SimulatedResource($assessment->scopeAttributes()));
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];

        return $this->act(fn () => $reopen->handle($request->user(), $assessment, $request->input('reason'), $key), 'asm::asm.ui.done_ok', route('asm.show', $assessment));
    }

    /** Penilai yang ditugaskan, atau peninjau dalam scope kandidat itu. */
    private function canRead(User $user, Assessment $a): bool
    {
        if ($a->evaluator_id === $user->id) {
            return true;
        }

        $subject = new SimulatedResource($a->scopeAttributes());

        return Gate::forUser($user)->allows('ASM.approve', $subject) || Gate::forUser($user)->allows('ASM.review', $subject);
    }
}
