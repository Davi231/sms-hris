<?php

namespace App\Modules\Kpi\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Kpi\Actions\ActivateKpiVersion;
use App\Modules\Kpi\Actions\CreateKpiTemplate;
use App\Modules\Kpi\Actions\DiscardKpiDraft;
use App\Modules\Kpi\Actions\RemoveKpiIndicator;
use App\Modules\Kpi\Actions\RetireKpiTemplate;
use App\Modules\Kpi\Actions\SaveKpiDraft;
use App\Modules\Kpi\Actions\SaveKpiIndicator;
use App\Modules\Kpi\Actions\StartKpiDraft;
use App\Modules\Kpi\IndicatorDefinition;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** UI-KPI-01 template indikator. Membaca cukup KPI.view; mengubah butuh KPI.configure seluruh perusahaan; perubahan lewat Action. */
class TemplateController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly KpiAccess $access) {}

    public function index(Request $request)
    {
        Gate::forUser($request->user())->authorize('KPI.view');
        $status = in_array($request->query('status'), KpiTemplate::STATUSES, true) ? $request->query('status') : '';
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = KpiTemplate::query()->with(['versions.indicators'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhereIn('id', KpiTemplateVersion::query()->where('name', 'like', $like)->select('template_id'))))
            ->orderBy('code')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('kpi::templates', ['rows' => $rows, 'status' => $status, 'search' => $search, 'canCreate' => Gate::allows('KPI.configure', $this->access->company())]);
    }

    public function create(Request $request)
    {
        $this->authorizeConfigure($request);

        return view('kpi::template_create');
    }

    public function store(Request $request, CreateKpiTemplate $create): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $made = null;
        $response = $this->act(function () use ($create, $request, $data, &$made) {
            return $made = $create->handle($request->user(), $data, $data['key']);
        }, 'kpi::kpi.ui.created_ok', route('kpi.templates'));

        return $made ? $response->setTargetUrl(route('kpi.templates.show', $made)) : $response;
    }

    public function show(Request $request, KpiTemplate $template, IndicatorDefinition $definition)
    {
        Gate::forUser($request->user())->authorize('KPI.view');
        $draft = $template->draft()?->load('indicators.formTemplate');
        $versions = $template->versions()->reorder()->where('status', '!=', 'draft')->orderByDesc('version')->with('indicators.formTemplate')->get();
        $canConfigure = Gate::allows('KPI.configure', $this->access->company());

        return view('kpi::template_show', [
            'template' => $template, 'draft' => $draft, 'versions' => $versions, 'canConfigure' => $canConfigure,
            'name' => ($draft ?? $versions->first())?->name ?? $template->code,
            'choices' => $definition->choices(),
            'activators' => User::withTrashed()->whereIn('id', $versions->pluck('activated_by')->filter())->pluck('name', 'id'),
        ]);
    }

    public function editIndicator(Request $request, KpiTemplate $template, KpiIndicator $indicator, IndicatorDefinition $definition)
    {
        $this->authorizeConfigure($request);
        abort_if($indicator->version->template_id !== $template->id || $indicator->version->status !== 'draft', 404);

        return view('kpi::indicator_edit', ['template' => $template, 'indicator' => $indicator, 'choices' => $definition->choices()]);
    }

    public function startDraft(Request $request, KpiTemplate $template, StartKpiDraft $start): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $start->handle($request->user(), $template, $data['key']), 'kpi::kpi.ui.draft_started', route('kpi.templates.show', $template));
    }

    public function saveDraft(Request $request, KpiTemplate $template, SaveKpiDraft $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $draft, $data, $data['key'], $version), 'kpi::kpi.ui.draft_saved', route('kpi.templates.show', $template));
    }

    public function discardDraft(Request $request, KpiTemplate $template, DiscardKpiDraft $discard): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $discard->handle($request->user(), $draft, $data['reason'], $data['key']), 'kpi::kpi.ui.draft_discarded', route('kpi.templates.show', $template));
    }

    public function activate(Request $request, KpiTemplate $template, ActivateKpiVersion $activate): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $activate->handle($request->user(), $draft, $data['reason'], $data['key'], $version), 'kpi::kpi.ui.activated_ok', route('kpi.templates.show', $template));
    }

    public function retire(Request $request, KpiTemplate $template, RetireKpiTemplate $retire): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $retire->handle($request->user(), $template, $data['reason'], $data['key']), 'kpi::kpi.ui.retired_ok', route('kpi.templates.show', $template));
    }

    public function addIndicator(Request $request, KpiTemplate $template, SaveKpiIndicator $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $this->indicatorData($request);

        return $this->act(fn () => $save->handle($request->user(), $draft, null, $data, $data['key']), 'kpi::kpi.ui.indicator_saved', route('kpi.templates.show', $template));
    }

    public function updateIndicator(Request $request, KpiTemplate $template, KpiIndicator $indicator, SaveKpiIndicator $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        abort_if($indicator->version_id !== $draft->id, 404);
        $data = $this->indicatorData($request);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $draft, $indicator, $data, $data['key'], $version), 'kpi::kpi.ui.indicator_saved', route('kpi.templates.show', $template));
    }

    public function removeIndicator(Request $request, KpiTemplate $template, KpiIndicator $indicator, RemoveKpiIndicator $remove): RedirectResponse
    {
        $this->authorizeConfigure($request);
        abort_if($indicator->version->template_id !== $template->id, 404);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $remove->handle($request->user(), $indicator, $data['key']), 'kpi::kpi.ui.indicator_removed', route('kpi.templates.show', $template));
    }

    private function authorizeConfigure(Request $request): void
    {
        Gate::forUser($request->user())->authorize('KPI.configure', $this->access->company());
    }

    private function draft(KpiTemplate $template): KpiTemplateVersion
    {
        return $template->draft() ?? abort(404);
    }

    /** @return array<string, mixed> */
    private function indicatorData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:150'], 'unit' => ['nullable', 'string', 'max:30'], 'weight' => ['required', 'string', 'max:10'],
            'direction' => ['required', 'string', 'max:8'], 'source' => ['required', 'string', 'max:20'], 'form_field' => ['nullable', 'string', 'max:80'], 'key' => ['required', 'string', 'max:100']]);
    }
}
