<?php

namespace App\Modules\Onboarding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Onboarding\Actions\CreateOnboarding;
use App\Modules\Onboarding\Actions\ProgressOnboarding;
use App\Modules\Onboarding\Actions\SaveRequirements;
use App\Modules\Onboarding\Actions\UpdateOnboardingItem;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Onboarding\Models\OnboardingItem;
use App\Modules\Onboarding\Models\Requirement;
use App\Modules\Onboarding\Onboarding;
use App\Modules\Project\Models\ServiceType;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: daftar proses, checklist, PIC, verifikasi, handover, aktivasi. Dibatasi unit; perubahan lewat Action. */
class OnboardingController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly Onboarding $onboarding) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), OnboardingCase::STATUSES, true) ? $request->query('status') : '';
        $rows = $this->onboarding->visible($request->user())->with(['employee', 'pic'])->when($status !== '', fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(20)->appends($request->query());

        return view('onb::index', ['rows' => $rows, 'status' => $status, 'missing' => $rows->getCollection()->mapWithKeys(fn (OnboardingCase $c) => [$c->id => count($this->onboarding->missing($c))]), 'canCreate' => Gate::allows('ONB.create')]);
    }

    public function show(Request $request, OnboardingCase $case)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('ONB.view', $case);
        $case->load(['employee', 'items', 'pic']);
        $scoped = new SimulatedResource($case->scopeAttributes());
        $status = $case->getAttribute('status');

        return view('onb::show', ['case' => $case,
            'satisfied' => $case->items->mapWithKeys(fn (OnboardingItem $i) => [$i->id => $this->onboarding->satisfied($i, $case->employee)]),
            'steps' => collect(ProgressOnboarding::STEPS)->filter(fn (array $s) => in_array($status, $s[1], true) && Gate::forUser($user)->allows($s[0], $scoped))->keys(),
            'canUpdate' => in_array($status, OnboardingCase::EDITABLE, true) && Gate::forUser($user)->allows('ONB.update', $case),
            'canWaive' => in_array($status, OnboardingCase::EDITABLE, true) && Gate::forUser($user)->allows('ONB.approve', $scoped),
            'placements' => Assignment::query()->whereNull('cancelled_at')->where('employee_id', $case->employee_id)->with(['project', 'site'])->orderBy('start_date')->get()]);
    }

    public function store(Request $request, CreateOnboarding $create): RedirectResponse
    {
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], 'start_date' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $create->handle($request->user(), $data['employee_number'], $data['start_date'], $data['key']), 'onb::onb.ui.done_ok', route('onb.index'));
    }

    public function item(Request $request, OnboardingItem $item, UpdateOnboardingItem $update): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ONB.view', $item->case);
        $data = $request->validate(['status' => ['required', 'string'], 'note' => ['nullable', 'string', 'max:500'], 'due_date' => ['nullable', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $update->handle($request->user(), $item, $data, $data['key']), 'onb::onb.ui.done_ok', route('onb.show', $item->case_id));
    }

    public function step(Request $request, OnboardingCase $case, string $step, ProgressOnboarding $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ONB.view', $case);
        $data = $request->validate(['pic' => ['nullable', 'string', 'max:150'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $case, $step, $data, $data['key']), 'onb::onb.ui.done_ok', route('onb.show', $case));
    }

    public function requirements(Request $request)
    {
        Gate::forUser($request->user())->authorize('ONB.update', new SimulatedResource([]));
        $service = (int) $request->query('service', 0) ?: null;
        $lines = Requirement::query()->where(fn ($q) => $service === null ? $q->whereNull('service_type_id') : $q->where('service_type_id', $service))->where('is_active', true)->orderBy('position')->get()
            ->map(fn (Requirement $r) => $r->label.' | '.$r->kind.' | '.($r->required ? 'ya' : 'tidak'))->implode("\n");

        return view('onb::requirements', ['service' => $service, 'services' => ServiceType::query()->where('is_active', true)->orderBy('name')->get(), 'lines' => $lines]);
    }

    public function saveRequirements(Request $request, SaveRequirements $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ONB.update', new SimulatedResource([]));
        $data = $request->validate(['service_type_id' => ['nullable', 'integer', 'exists:service_types,id'], 'requirements' => ['required', 'string', 'max:4000'], 'key' => ['required', 'string', 'max:100']]);
        $service = isset($data['service_type_id']) ? (int) $data['service_type_id'] : null;

        return $this->act(fn () => $save->handle($request->user(), $service, $data['requirements'], $data['key']), 'onb::onb.ui.done_ok', route('onb.requirements', array_filter(['service' => $service])));
    }
}
