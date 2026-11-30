<?php

namespace App\Modules\Form\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Form\FormAccess;
use App\Modules\Form\FormResolver;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Shift\ShiftRules;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-FRM-01 halaman baca: daftar, rincian dan draf, preview, ubah field, dan template yang berlaku bagi seorang karyawan. */
class TemplateController extends Controller
{
    public function __construct(private readonly FormAccess $access) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), FormTemplate::STATUSES, true) ? $request->query('status') : '';
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = FormTemplate::query()->with(['versions.fields'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhereIn('id', FormTemplateVersion::query()->where('name', 'like', $like)->select('template_id'))))
            ->orderBy('code')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('frm::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'today' => BusinessDate::today(),
            'canCreate' => Gate::allows('FRM.configure', $this->access->company())]);
    }

    public function create(Request $request)
    {
        Gate::forUser($request->user())->authorize('FRM.configure', $this->access->company());

        return view('frm::create');
    }

    public function show(Request $request, FormTemplate $template)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('FRM.view');
        $draft = $template->draft()?->load('fields');
        $versions = $template->versions()->reorder()->where('status', '!=', 'draft')->orderByDesc('version')->with('fields')->get();
        $assignments = $template->assignments()->with(['serviceType', 'project', 'employee'])->orderByDesc('starts_on')->orderByDesc('id')->get()
            ->filter(fn (FormAssignment $a) => Gate::forUser($user)->allows('FRM.view', $a))->values();
        $canAssign = Gate::forUser($user)->allows('FRM.assign');
        $companyAssign = $canAssign && Gate::forUser($user)->allows('FRM.assign', $this->access->company());

        return view('frm::show', [
            'template' => $template, 'draft' => $draft, 'versions' => $versions, 'assignments' => $assignments, 'today' => BusinessDate::today(),
            'name' => ($draft ?? $versions->first())?->name ?? $template->code,
            'publishers' => User::withTrashed()->whereIn('id', $versions->pluck('published_by')->filter())->pluck('name', 'id'),
            'canConfigure' => Gate::forUser($user)->allows('FRM.configure', $this->access->company()),
            'canPublish' => Gate::forUser($user)->allows('FRM.publish', $this->access->company()),
            'canAssign' => $canAssign, 'companyAssign' => $companyAssign,
            'endable' => $canAssign ? $assignments->filter(fn (FormAssignment $a) => Gate::forUser($user)->allows('FRM.assign', $a))->pluck('id')->flip() : collect(),
            'services' => $companyAssign ? ServiceType::query()->where('is_active', true)->orderBy('name')->get() : collect(),
            'projects' => $canAssign ? Project::query()->whereNotIn('status', ['closed', 'cancelled'])->orderBy('code')->get()
                ->filter(fn (Project $p) => Gate::forUser($user)->allows('FRM.assign', $this->access->project($p->id)))->values() : collect(),
        ]);
    }

    public function preview(Request $request, FormTemplate $template, FormTemplateVersion $version)
    {
        Gate::forUser($request->user())->authorize('FRM.view');
        abort_if($version->template_id !== $template->id, 404);

        return view('frm::preview', ['template' => $template, 'version' => $version->load('fields')]);
    }

    public function editField(Request $request, FormTemplate $template, FormField $field)
    {
        Gate::forUser($request->user())->authorize('FRM.configure', $this->access->company());
        abort_if($field->version->template_id !== $template->id || $field->version->status !== 'draft', 404);

        return view('frm::edit_field', ['template' => $template, 'field' => $field]);
    }

    public function applicable(Request $request, EmployeeRecordScope $scope, FormResolver $resolver)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('FRM.view');
        $number = trim((string) $request->query('number', ''));

        try {
            $date = $request->query('date') ? ShiftRules::date($request->query('date'), 'date') : BusinessDate::today();
        } catch (ValidationException) {
            $date = BusinessDate::today();
        }

        // Di luar akses tidak dibedakan dari nomor yang tidak ada.
        $employee = $number === '' ? null : $scope->employees($user, ['FRM.view'])->where('employee_number', $number)->first();

        return view('frm::applicable', ['number' => $number, 'date' => $date, 'employee' => $employee, 'unknown' => $number !== '' && $employee === null,
            'results' => $employee ? $resolver->for($employee, $date) : collect()]);
    }
}
