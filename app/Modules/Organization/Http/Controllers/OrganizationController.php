<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Actions\SavePositionChange;
use App\Modules\Organization\Actions\SaveSupervisorChange;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Organization\OrgGraph;
use App\Modules\Organization\OrgScope;
use App\Support\Concurrency\RecordVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * UI-ORG-01 (`/people/organization`): unit, jabatan, atasan, dan bagan. Daftar dibatasi scope (OrgScope); objek di luar scope = 404,
 * tanpa izin = 403. Semua perubahan lewat Action (draf -> ajukan -> approval); halaman tidak mengubah struktur langsung.
 */
class OrganizationController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly OrgGraph $graph, private readonly OrgScope $scope) {}

    public function index(Request $request, AccessEvaluator $evaluator)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), ['positions', 'supervisors', 'chart'], true) ? $request->query('tab') : 'units';
        $on = $this->date($request->query('on'));
        $visible = $this->scope->visibleUnitIds($user, $on);
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $type = (string) $request->query('type', '');
        $state = in_array($request->query('state'), ['active', 'inactive', 'pending'], true) ? $request->query('state') : '';
        $unitFilter = (int) $request->query('unit', 0);

        $units = $this->graph->unitsOn($on);
        $unitNames = $units->mapWithKeys(fn ($v) => [$v->unit_id => $v->name]);
        $data = ['tab' => $tab, 'on' => $on, 'search' => $search, 'type' => $type, 'state' => $state, 'unitFilter' => $unitFilter, 'unitNames' => $unitNames];

        if ($tab === 'units') {
            $open = OrgUnitVersion::query()->whereIn('status', ['draft', 'in_review', 'returned'])->get()->groupBy('unit_id');
            $data['rows'] = OrgUnit::query()->get()->filter(fn ($u) => $visible === null || in_array($u->id, $visible, true))->map(function (OrgUnit $u) use ($units, $open, $unitNames) {
                $live = $units->get($u->id);

                return ['unit' => $u, 'live' => $live, 'open' => $open->get($u->id)?->first(), 'parent' => $live?->parent_unit_id ? ($unitNames[$live->parent_unit_id] ?? null) : null, 'state' => $live === null ? 'pending' : ($live->is_active ? 'active' : 'inactive')];
            })->filter(fn ($r) => ($type === '' || $r['unit']->type === $type) && ($state === '' || $r['state'] === $state)
                && ($search === '' || str_contains(mb_strtolower($r['unit']->code.' '.($r['live']?->name ?? $r['open']?->name ?? '')), $search))
                && ($unitFilter === 0 || ($r['live']?->parent_unit_id === $unitFilter)))->sortBy(fn ($r) => $r['unit']->code)->values();
        } elseif ($tab === 'positions') {
            $positions = $this->graph->positionsOn($on);
            $open = OrgPositionVersion::query()->whereIn('status', ['draft', 'in_review', 'returned'])->get()->groupBy('position_id');
            $data['rows'] = OrgPosition::query()->get()->map(function (OrgPosition $p) use ($positions, $open) {
                $live = $positions->get($p->id);
                $draft = $open->get($p->id)?->first();

                return ['position' => $p, 'live' => $live, 'open' => $draft, 'unit_id' => ($live ?? $draft)?->unit_id, 'state' => $live === null ? 'pending' : ($live->is_active ? 'active' : 'inactive')];
            })->filter(fn ($r) => ($visible === null || in_array($r['unit_id'], $visible, true)) && ($state === '' || $r['state'] === $state) && ($unitFilter === 0 || $r['unit_id'] === $unitFilter)
                && ($search === '' || str_contains(mb_strtolower($r['position']->code.' '.($r['live']?->name ?? $r['open']?->name ?? '')), $search)))->sortBy(fn ($r) => $r['position']->code)->values();
        } elseif ($tab === 'supervisors') {
            $links = OrgSupervisorLink::query()->with(['subject', 'supervisor'])->latest('id')->limit(500)->get()
                ->filter(fn ($l) => $evaluator->simulate($user, 'ORG.view', new SimulatedResource(['subject_user_id' => $l->subject_user_id]))->allowed)->groupBy('subject_user_id');
            $data['rows'] = $links->map(function ($group, $subjectId) use ($on) {
                $subject = $group->first()->subject;
                $current = $this->graph->supervisorOn($subjectId, $on);

                return ['subject' => $subject, 'current' => $current ? User::query()->find($current) : null, 'open' => $group->first(fn ($l) => in_array($l->status, ['draft', 'in_review', 'returned'], true)), 'links' => $group];
            })->filter(fn ($r) => $search === '' || str_contains(mb_strtolower(($r['subject']?->name ?? '').' '.($r['subject']?->email ?? '')), $search))->sortBy(fn ($r) => $r['subject']?->name)->values();
        } else {
            $data['tree'] = $this->nodes($this->graph->tree($on, $visible));
        }

        $data['supervisorVersion'] = RecordVersion::of(OrgSupervisorLink::openChanges()); // UX-14
        $data['parents'] = $units->filter(fn ($v) => $v->is_active && ($visible === null || in_array($v->unit_id, $visible, true)))->sortBy('name');
        $data['canCreate'] = Access::allows('ORG.create');
        $data['canUpdate'] = Access::allows('ORG.update');

        return view('org::index', $data);
    }

    public function showUnit(Request $request, OrgUnit $unit)
    {
        $versions = $unit->versions()->get();
        $latest = $versions->first();
        Gate::forUser($request->user())->authorize('ORG.view', $latest);
        $on = BusinessDate::now();
        $visible = $this->scope->visibleUnitIds($request->user(), $on);
        $inScope = fn ($v) => $v->is_active && ($visible === null || in_array($v->unit_id, $visible, true));

        return view('org::unit', [
            'unit' => $unit, 'versions' => $versions, 'live' => $this->graph->unitVersionOn($unit->id, $on), 'parents' => $this->graph->unitsOn($on)->filter(fn ($v) => $inScope($v) && $v->unit_id !== $unit->id)->sortBy('name'),
            'names' => $this->graph->unitsOn($on)->mapWithKeys(fn ($v) => [$v->unit_id => $v->name]), 'open' => $versions->first(fn ($v) => in_array($v->status, ['draft', 'returned', 'in_review'], true)),
            'canUpdate' => Access::allows('ORG.update', $latest), 'canSubmit' => Access::allows('ORG.submit', $latest),
        ]);
    }

    public function showPosition(Request $request, OrgPosition $position)
    {
        $versions = $position->versions()->get();
        $latest = $versions->first();
        Gate::forUser($request->user())->authorize('ORG.view', $latest);
        $on = BusinessDate::now();
        $visible = $this->scope->visibleUnitIds($request->user(), $on);

        return view('org::position', [
            'position' => $position, 'versions' => $versions, 'live' => $this->graph->positionVersionOn($position->id, $on), 'units' => $this->graph->unitsOn($on)->filter(fn ($v) => $v->is_active && ($visible === null || in_array($v->unit_id, $visible, true)))->sortBy('name'),
            'names' => $this->graph->unitsOn($on)->mapWithKeys(fn ($v) => [$v->unit_id => $v->name]), 'open' => $versions->first(fn ($v) => in_array($v->status, ['draft', 'returned', 'in_review'], true)),
            'canUpdate' => Access::allows('ORG.update', $latest), 'canSubmit' => Access::allows('ORG.submit', $latest),
        ]);
    }

    public function storeUnit(Request $request, SaveUnitChange $save): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'type' => ['required', 'string', 'max:20'], 'name' => ['required', 'string', 'max:120'], 'parent_unit_id' => ['nullable', 'integer'],
            'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data + ['is_active' => true], $data['key']), 'org::org.ui.saved_ok', route('org.index'));
    }

    public function updateUnit(Request $request, OrgUnit $unit, SaveUnitChange $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ORG.view', $unit->versions()->first());
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'parent_unit_id' => ['nullable', 'integer'], 'is_active' => ['required', 'in:0,1'],
            'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $unit, ['is_active' => $data['is_active'] === '1'] + $data, $data['key'], $version), 'org::org.ui.saved_ok', route('org.units.show', $unit));
    }

    public function storePosition(Request $request, SavePositionChange $save): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'unit_id' => ['required', 'integer'], 'level' => ['required', 'integer'],
            'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data + ['is_active' => true], $data['key']), 'org::org.ui.saved_ok', route('org.index', ['tab' => 'positions']));
    }

    public function updatePosition(Request $request, OrgPosition $position, SavePositionChange $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('ORG.view', $position->versions()->first());
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'unit_id' => ['required', 'integer'], 'level' => ['required', 'integer'], 'is_active' => ['required', 'in:0,1'],
            'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $position, ['is_active' => $data['is_active'] === '1'] + $data, $data['key'], $version), 'org::org.ui.saved_ok', route('org.positions.show', $position));
    }

    public function storeSupervisor(Request $request, SaveSupervisorChange $save): RedirectResponse
    {
        $data = $request->validate(['subject_email' => ['required', 'email', 'max:190'], 'supervisor_email' => ['nullable', 'email', 'max:190'], 'effective_from' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $subject = User::query()->where('email', $data['subject_email'])->first() ?? throw ValidationException::withMessages(['subject_email' => __('org::org.errors.person_not_found')]);
        $supervisor = ! empty($data['supervisor_email']) ? (User::query()->where('email', $data['supervisor_email'])->first() ?? throw ValidationException::withMessages(['supervisor_email' => __('org::org.errors.person_not_found')])) : null;

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), ['subject_user_id' => $subject->id, 'supervisor_user_id' => $supervisor?->id] + $data, $data['key'], $version), 'org::org.ui.saved_ok', route('org.index', ['tab' => 'supervisors']));
    }

    /** Mengajukan perubahan (unit | position | supervisor) ke approval. Di luar scope = 404 (diputuskan Gate pada Action). */
    public function submit(Request $request, string $type, int $change, SubmitOrgChange $submit): RedirectResponse
    {
        $model = match ($type) {
            'unit' => OrgUnitVersion::query()->find($change), 'position' => OrgPositionVersion::query()->find($change), 'supervisor' => OrgSupervisorLink::query()->find($change), default => null,
        } ?? abort(404);
        $request->validate(['key' => ['required', 'string', 'max:100']]);

        try {
            Gate::forUser($request->user())->authorize('ORG.view', $model);
        } catch (Throwable $e) {
            abort(404);
        }

        return $this->act(fn () => $submit->handle($request->user(), $model, $request->input('key')), 'org::org.ui.submitted_ok', url()->previous());
    }

    private function date(?string $value): Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : BusinessDate::now();
        } catch (Throwable) {
            return BusinessDate::now();
        }
    }

    /** @param list<array> $tree */
    private function nodes(array $tree): array
    {
        return array_map(fn ($n) => [
            'label' => $n['name'], 'meta' => $n['code'].' · '.__('org::org.types.'.$n['type']), 'href' => route('org.units.show', $n['id']), 'children' => $this->nodes($n['children']),
        ], $tree);
    }
}
