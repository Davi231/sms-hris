<?php

namespace App\Modules\Config\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Config\Actions\PublishParameter;
use App\Modules\Config\Actions\ReturnParameter;
use App\Modules\Config\Actions\RollbackParameter;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Actions\ValidateParameter;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\ParameterFormatter;
use App\Modules\Config\Parameters;
use App\Modules\Config\ParameterStates;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * UI-CFG-01 (`/settings`). Rute dijaga `can:` (CFG.view/configure/publish); Action di baliknya memeriksa ulang.
 * Nilai konfigurasi bersifat global (scope perusahaan), jadi tidak ada objek per scope; kunci tidak dikenal = 404.
 */
class ConfigController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly Parameters $parameters) {}

    public function index(Request $request)
    {
        $group = (string) $request->query('group', '');
        $provisional = $request->boolean('provisional');
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $rows = SystemParameter::query()->get()->groupBy('key');
        $today = BusinessDate::now();

        $items = collect($this->parameters->definitions())->map(function (array $d, string $key) use ($rows, $today) {
            $versions = $rows->get($key, collect());
            $states = ParameterStates::for($versions, $today);
            $effective = $versions->first(fn ($v) => $states[$v->id] === 'effective');

            return $d + [
                'label' => ParameterFormatter::label($key), 'current' => $this->parameters->get($key), 'source' => $effective?->version,
                'open' => $versions->first(fn ($v) => in_array($v->status, ['draft', 'validated'], true))?->status,
                'scheduled' => $versions->contains(fn ($v) => $states[$v->id] === 'scheduled'),
                'provisional' => $d['dec'] !== null && $effective === null,
            ];
        })->filter(fn ($i) => ($group === '' || $i['group'] === $group) && (! $provisional || $i['provisional'])
            && ($search === '' || str_contains(mb_strtolower($i['key'].' '.$i['label']), $search)))->values();

        return view('cfg::index', [
            'items' => $items, 'groups' => collect($this->parameters->definitions())->pluck('group')->unique()->sort()->values(),
            'group' => $group, 'provisional' => $provisional, 'search' => $search,
        ]);
    }

    public function show(Request $request, string $key)
    {
        abort_unless($this->parameters->has($key), 404);

        $definition = $this->parameters->definition($key);
        $versions = SystemParameter::query()->where('key', $key)->orderByDesc('version')->get();
        $states = ParameterStates::for($versions, BusinessDate::now());
        $names = User::query()->whereIn('id', $versions->flatMap(fn ($v) => [$v->created_by, $v->last_edited_by, $v->validated_by, $v->approved_by])->filter()->unique())->pluck('name', 'id');

        return view('cfg::show', [
            'definition' => $definition, 'label' => ParameterFormatter::label($key), 'impact' => ParameterFormatter::impact($key), 'versions' => $versions, 'states' => $states, 'names' => $names,
            'current' => $this->parameters->get($key), 'currentVersion' => $this->parameters->versionOn($key),
            'before' => $versions->mapWithKeys(fn ($v) => [$v->id => $this->parameters->get($key, $v->effective_from->copy()->subDay())]),
            'open' => $versions->first(fn ($v) => in_array($v->status, ['draft', 'validated'], true)),
        ]);
    }

    public function draft(Request $request, string $key, SaveParameterDraft $save): RedirectResponse
    {
        abort_unless($this->parameters->has($key), 404);
        $data = $request->validate(['value' => ['present'], 'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $key, $data['value'], $data['effective_from'], $data['reason'] ?? null, $data['key']), 'cfg::cfg.ui.draft_saved', route('cfg.show', $key));
    }

    public function validateVersion(Request $request, string $key, int $version, ValidateParameter $validate): RedirectResponse
    {
        $row = $this->version($key, $version);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $validate->handle($request->user(), $row, $data['key']), 'cfg::cfg.ui.validated_ok', route('cfg.show', $key));
    }

    public function publish(Request $request, string $key, int $version, PublishParameter $publish): RedirectResponse
    {
        $row = $this->version($key, $version);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $publish->handle($request->user(), $row, $data['key']), 'cfg::cfg.ui.published_ok', route('cfg.show', $key));
    }

    public function return(Request $request, string $key, int $version, ReturnParameter $return): RedirectResponse
    {
        $row = $this->version($key, $version);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $return->handle($request->user(), $row, $data['reason'], $data['key']), 'cfg::cfg.ui.returned_ok', route('cfg.show', $key));
    }

    public function rollback(Request $request, string $key, RollbackParameter $rollback): RedirectResponse
    {
        abort_unless($this->parameters->has($key), 404);
        $data = $request->validate(['source_version' => ['required', 'integer'], 'effective_from' => ['nullable', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $rollback->handle($request->user(), $key, (int) $data['source_version'], $data['effective_from'] ?? null, $data['reason'] ?? null, $data['key']), 'cfg::cfg.ui.rollback_ok', route('cfg.show', $key));
    }

    private function version(string $key, int $version): SystemParameter
    {
        abort_unless($this->parameters->has($key), 404);

        return SystemParameter::query()->where('key', $key)->where('version', $version)->first() ?? abort(404);
    }
}
