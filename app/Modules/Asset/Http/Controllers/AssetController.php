<?php

namespace App\Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Asset\Actions\AdjustStock;
use App\Modules\Asset\Actions\HandOverAsset;
use App\Modules\Asset\Actions\ProgressAsset;
use App\Modules\Asset\Actions\ReturnAsset;
use App\Modules\Asset\Actions\SaveAsset;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Modules\Asset\Models\Handover;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Management: inventaris, serah terima, pengembalian, dan rekap sesuai site. */
class AssetController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly AssetRules $rules) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $status = in_array($request->query('status'), Asset::STATUSES, true) ? $request->query('status') : '';
        $kind = in_array($request->query('kind'), Asset::KINDS, true) ? $request->query('kind') : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->rules->visible(Asset::query(), $user)->with('site')
            ->when($status !== '', fn ($q) => $q->where('status', $status))->when($kind !== '', fn ($q) => $q->where('kind', $kind))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('code')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('ast::index', ['rows' => $rows, 'status' => $status, 'kind' => $kind, 'search' => $search, 'canManage' => Gate::forUser($user)->allows('AST.manage'), 'sites' => $this->sites($user)]);
    }

    public function show(Request $request, Asset $asset)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('AST.view', $asset);
        $canManage = Gate::forUser($user)->allows('AST.manage', $asset);

        return view('ast::show', ['asset' => $asset->load('site'), 'version' => RecordVersion::of(Asset::query()->findOrFail($asset->id)), 'handovers' => $asset->handovers()->with(['employee', 'site'])->limit(50)->get(),
            'canManage' => $canManage, 'sites' => $this->sites($user),
            'steps' => collect(ProgressAsset::STEPS)->filter(fn (array $from) => $canManage && in_array($asset->status, $from, true))->keys()]);
    }

    /** AST-004: stok dan aset yang masih dipegang. */
    public function recap(Request $request)
    {
        $user = $request->user();
        $assets = $this->rules->visible(Asset::query(), $user)->get();

        return view('ast::recap', [
            'summary' => $assets->groupBy('type')->map(fn ($rows) => ['units' => $rows->where('kind', 'unit')->count(), 'available' => $rows->where('kind', 'unit')->where('status', 'available')->count(),
                'assigned' => $rows->where('status', 'assigned')->count(), 'repair' => $rows->where('status', 'repair')->count(), 'lost' => $rows->where('status', 'lost')->count(), 'stock' => (int) $rows->where('kind', 'consumable')->sum('stock')])->sortKeys(),
            'outstanding' => Handover::query()->outstanding()->whereIn('asset_id', $assets->pluck('id'))->with(['asset', 'employee', 'site'])->orderBy('assigned_on')->paginate(30),
        ]);
    }

    public function store(Request $request, SaveAsset $save): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40'], 'kind' => ['required', 'string'], ...$this->assetRules()]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'ast::ast.ui.done_ok', route('ast.index'));
    }

    public function update(Request $request, Asset $asset, SaveAsset $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('AST.manage', $asset);
        $data = $request->validate($this->assetRules());
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key'], $asset, $version), 'ast::ast.ui.done_ok');
    }

    public function stock(Request $request, Asset $asset, AdjustStock $adjust): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('AST.manage', $asset);
        $data = $request->validate(['change' => ['required', 'string', 'max:8'], 'reason' => ['required', 'string', 'max:300'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $adjust->handle($request->user(), $asset, $data['change'], $data['reason'], $data['key']), 'ast::ast.ui.done_ok');
    }

    public function handover(Request $request, Asset $asset, HandOverAsset $handOver): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('AST.manage', $asset);
        $data = $request->validate(['employee_number' => ['nullable', 'string', 'max:30'], 'site_id' => ['nullable', 'integer'], 'quantity' => ['nullable', 'integer'], 'assigned_on' => ['nullable', 'string'], 'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $handOver->handle($request->user(), $asset, $data, $data['key']), 'ast::ast.ui.done_ok');
    }

    public function giveBack(Request $request, Asset $asset, Handover $handover, ReturnAsset $return): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('AST.manage', $asset);
        abort_unless($handover->asset_id === (int) $asset->id, 404);
        $data = $request->validate(['outcome' => ['required', 'string'], 'returned_on' => ['nullable', 'string'], 'incident_report' => ['nullable', 'string', 'max:3000'], 'incident' => ['nullable', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $return->handle($request->user(), $handover, $data, $data['key']), 'ast::ast.ui.done_ok');
    }

    public function step(Request $request, Asset $asset, string $step, ProgressAsset $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('AST.manage', $asset);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $asset, $step, $data['reason'], $data['key']), 'ast::ast.ui.done_ok');
    }

    public function incident(Request $request, Asset $asset, Handover $handover, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('AST.view', $asset);
        abort_unless($handover->asset_id === (int) $asset->id && $handover->incident_path !== null && Storage::disk('asset')->exists($handover->incident_path), 404);
        $audit->record('asset.incident.downloaded', actor: $request->user(), object: $asset, critical: true, metadata: ['handover' => $handover->id]);

        return Storage::disk('asset')->download($handover->incident_path, $handover->incident_name, ['Content-Type' => $handover->incident_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, list<string>> */
    private function assetRules(): array
    {
        return ['name' => ['required', 'string', 'max:150'], 'type' => ['required', 'string', 'max:60'], 'site_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']];
    }

    /** @return array<int, string> site yang boleh dikelola */
    private function sites($user): array
    {
        return Site::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Site $s) => Gate::forUser($user)->allows('AST.manage', new SimulatedResource(['site' => [$s->id], 'region' => array_values(array_filter([(int) $s->region_id]))])))->pluck('name', 'id')->all();
    }
}
