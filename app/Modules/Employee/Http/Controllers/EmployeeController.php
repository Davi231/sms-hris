<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Document\DocumentScope;
use App\Modules\Document\Models\Document;
use App\Modules\Employee\Actions\ActivateEmployee;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Actions\RevealSensitiveField;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Employee\EmployeeBankReader;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\EmployeeIntegrations;
use App\Modules\Employee\EmployeePanels;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\EmployeeScope;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * UI-EMP-01 (`/people/employees`, portal Management dan Employee). Daftar dibatasi scope (EmployeeScope); objek di luar scope = 404, tanpa izin = 403.
 * NIK dan rekening selalu dimasking; nilai penuh lewat RevealSensitiveField (hak field + audit). Semua perubahan lewat Action.
 */
class EmployeeController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly OrgGraph $graph, private readonly EmployeeEmploymentReader $employments) {}

    public function index(Request $request, EmployeeScope $scope, EmployeeIntegrations $integrations)
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['draft', 'validated', 'active', 'inactive'], true) ? $request->query('status') : '';
        $group = (int) $request->query('group', 0);
        $unit = (int) $request->query('unit', 0);
        $site = (int) $request->query('site', 0);
        $on = BusinessDate::now();
        $units = $this->graph->unitsOn($on);

        $rows = $scope->apply(Employee::query(), $request->user(), 'EMP.view')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('employee_number', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($unit > 0, fn ($q) => $q->whereIn('employees.id', $this->employments->employeeIdsWhere('unit_id', [$unit], $on)))
            ->when($group > 0, fn ($q) => $q->whereIn('employees.id', $this->employments->employeeIdsWhere('unit_id', array_merge([$group], $this->graph->descendants($group, $on)), $on)))
            // Site = tempat karyawan ditempatkan hari ini (EMP-001); tanpa penyedia penempatan, tidak ada yang cocok.
            ->when($site > 0, fn ($q) => $q->where(function ($w) use ($integrations, $site) {
                $w->whereRaw('1 = 0');

                foreach ($integrations->employeeIdQueries('site', [$site]) as $ids) {
                    $w->orWhereIn('employees.id', $ids);
                }
            }))
            ->orderBy('employee_number')->paginate(15)->withPath($request->url())->appends($request->query());

        $positions = $this->graph->positionsOn($on);
        $rows->getCollection()->transform(function (Employee $e) use ($on, $units, $positions) {
            $employment = $e->currentEmployment($on) ?? $e->employments->last();
            $e->setAttribute('unit_name', $employment ? ($units->get($employment->unit_id)?->name ?? '–') : '–');
            $e->setAttribute('position_name', $employment ? ($positions->get($employment->position_id)?->name ?? '–') : '–');
            $e->setAttribute('group_name', $employment && ($g = $this->graph->serviceGroupOf($employment->unit_id, $on)) ? ($units->get($g)?->name) : null);

            return $e;
        });

        return view('emp::index', [
            'site' => $site,
            // Pilihan dan nama site hanya dari karyawan yang boleh dilihat.
            'siteOptions' => $integrations->siteOptions($scope->apply(Employee::query(), $request->user(), 'EMP.view')->select('employees.id')),
            'siteNames' => $integrations->currentSites($rows->getCollection()->pluck('id')->all()),
            'rows' => $rows, 'search' => $search, 'status' => $status, 'group' => $group, 'unit' => $unit,
            'groups' => $units->filter(fn ($v) => $v->unit->type === 'service_group' && $v->is_active), 'unitOptions' => $units->filter(fn ($v) => $v->is_active)->sortBy('name'),
            'canCreate' => Access::allows('EMP.create'), 'canImport' => Access::allows('EMP.import'),
            'positions' => $positions->filter(fn ($p) => $p->is_active), 'units' => $units->filter(fn ($v) => $v->is_active),
        ]);
    }

    public function show(Request $request, Employee $employee, EmployeeBankReader $bank, DocumentScope $documents, AccessEvaluator $evaluator)
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);

        return $this->render($request, $employee, 'emp::show', $bank, $documents, $evaluator, false);
    }

    /** Profil sendiri (portal Employee): data akun yang ditautkan. */
    public function me(Request $request, EmployeeBankReader $bank, DocumentScope $documents, AccessEvaluator $evaluator)
    {
        $employee = Employee::query()->where('user_id', $request->user()->getKey())->first();

        if ($employee === null) {
            return view('emp::me-empty');
        }

        Gate::forUser($request->user())->authorize('EMP.view', $employee);

        return $this->render($request, $employee, 'emp::show', $bank, $documents, $evaluator, true);
    }

    private function render(Request $request, Employee $employee, string $view, EmployeeBankReader $bank, DocumentScope $documents, AccessEvaluator $evaluator, bool $own)
    {
        $user = $request->user();
        // Tab dari modul lain (mis. penempatan) hanya untuk portal Management dan hanya bila berizin.
        $panels = $own ? [] : array_filter(app(EmployeePanels::class)->all(), fn (array $panel) => Access::allows($panel['permission']));
        $tab = in_array($request->query('tab'), ['bank', 'documents', 'history', ...array_keys($panels)], true) ? $request->query('tab') : 'profile';
        $on = BusinessDate::now();
        $units = $this->graph->unitsOn($on)->filter(fn ($v) => $v->is_active);
        $field = fn (string $f) => $evaluator->simulate($user, 'EMP.view', $employee, null, ['field' => $f, 'level' => 'view'])->allowed;

        return view($view, [
            'panels' => $panels, 'panel' => isset($panels[$tab]) ? $panels[$tab]['render']($employee, $request) : null,
            'employee' => $employee->load(['employments', 'bankAccounts', 'changes']), 'tab' => $tab, 'own' => $own, 'current' => $employee->currentEmployment($on), 'units' => $units,
            'allUnits' => $this->graph->unitsOn($on), 'allPositions' => $this->graph->positionsOn($on), 'positions' => $this->graph->positionsOn($on)->filter(fn ($p) => $p->is_active),
            'bank' => $bank->activeOn($employee, $on), 'pending' => $employee->changes->where('status', 'in_review')->keyBy('kind'),
            'can' => [
                'update' => ! $own && Access::allows('EMP.update', $employee), 'submit' => Access::allows('EMP.submit', $employee),
                'nik' => $field('employee.nik'), 'bank' => $field('employee.bank_account'), 'docView' => Access::allows('DOC.view'), 'docCreate' => Access::allows('DOC.create'),
            ],
            'documents' => $tab === 'documents' && Access::allows('DOC.view')
                ? $documents->apply(Document::query()->where('owner_type', 'employee')->where('owner_id', $employee->id), $user, 'DOC.view')->latest('id')->limit(50)->get() : collect(),
            'sensitive' => (array) app(Parameters::class)->get('emp.sensitive_fields'),
            'creators' => User::query()->whereIn('id', $employee->changes->pluck('created_by')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, CreateEmployee $create): RedirectResponse
    {
        $data = $request->validate(['full_name' => ['required', 'string', 'max:150'], 'nik' => ['nullable', 'string', 'max:30'], 'birth_date' => ['nullable', 'date'], 'join_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:10'], 'unit_id' => ['required', 'integer'], 'position_id' => ['required', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $create->handle($request->user(), array_diff_key($data, array_flip(['unit_id', 'position_id', 'key'])), ['unit_id' => (int) $data['unit_id'], 'position_id' => (int) $data['position_id']], $data['key']),
            'emp::emp.ui.created_ok', route('emp.index'));
    }

    public function updateProfile(Request $request, Employee $employee, UpdateEmployeeProfile $update): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $own = $request->boolean('own');
        $data = $request->validate(['key' => ['required', 'string', 'max:100']] + array_fill_keys([...EmployeeRules::CONTACT_FIELDS, ...EmployeeRules::IDENTITY_FIELDS, 'join_date'], ['nullable']));
        $fields = array_intersect_key($data, array_flip([...EmployeeRules::CONTACT_FIELDS, ...EmployeeRules::IDENTITY_FIELDS, 'join_date']));
        $fields = array_filter($fields, fn ($v) => $v !== null);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $update->handle($request->user(), $employee, $fields, $data['key'], own: $own, expectedVersion: $version), 'emp::emp.ui.saved_ok', $own ? route('emp.me') : route('emp.show', $employee));
    }

    public function changeEmployment(Request $request, Employee $employee, ChangeEmployment $change): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['unit_id' => ['required', 'integer'], 'position_id' => ['required', 'integer'], 'effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $change->handle($request->user(), $employee, (int) $data['unit_id'], (int) $data['position_id'], $data['effective_from'], $data['reason'] ?? null, $data['key'], $version), 'emp::emp.ui.saved_ok', route('emp.show', $employee));
    }

    public function submitChange(Request $request, Employee $employee, SubmitSensitiveChange $submit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['kind' => ['required', 'in:identity,bank'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $payload = array_filter($request->only(['full_name', 'nik', 'birth_date', 'birth_place', 'gender', 'bank_name', 'account_number', 'account_holder']), fn ($v) => $v !== null && $v !== '');
        $own = $employee->user_id === $request->user()->getKey();

        return $this->act(fn () => $submit->handle($request->user(), $employee, $data['kind'], $payload, $data['reason'] ?? null, $data['key']), 'emp::emp.ui.submitted_ok', $own && $request->boolean('own') ? route('emp.me', ['tab' => 'history']) : route('emp.show', [$employee, 'tab' => 'history']));
    }

    public function validateEmployee(Request $request, Employee $employee, ValidateEmployee $validate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $validate->handle($request->user(), $employee, $data['key']), 'emp::emp.ui.validated_ok', route('emp.show', $employee));
    }

    public function activate(Request $request, Employee $employee, ActivateEmployee $activate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $activate->handle($request->user(), $employee, $data['key']), 'emp::emp.ui.activated_ok', route('emp.show', $employee));
    }

    public function deactivate(Request $request, Employee $employee, DeactivateEmployee $deactivate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $deactivate->handle($request->user(), $employee, $data['reason'], $data['key']), 'emp::emp.ui.deactivated_ok', route('emp.show', $employee));
    }

    public function linkAccount(Request $request, Employee $employee, LinkEmployeeAccount $link): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'key' => ['required', 'string', 'max:100']]);
        $account = User::query()->where('email', $data['email'])->first() ?? throw ValidationException::withMessages(['email' => __('emp::emp.errors.account_unavailable')]);

        return $this->act(fn () => $link->handle($request->user(), $employee, $account, $data['key']), 'emp::emp.ui.linked_ok', route('emp.show', $employee));
    }

    /** Membuka NIK/rekening lengkap SATU kali (flash): hak field + audit kritis di Action. */
    public function reveal(Request $request, Employee $employee, string $field, RevealSensitiveField $reveal): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('EMP.view', $employee);
        $value = $reveal->handle($request->user(), $employee, $field);

        return back()->with('revealed', ['field' => $field, 'value' => $value]);
    }
}
