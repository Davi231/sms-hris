<?php

namespace App\Modules\Work\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\FormResolver;
use App\Modules\Shift\ShiftRules;
use App\Modules\Work\Actions\AddWorkPhotos;
use App\Modules\Work\Actions\RemoveWorkPhotos;
use App\Modules\Work\Actions\SaveWorkReport;
use App\Modules\Work\Actions\SubmitWorkReport;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\Models\WorkReportPhoto;
use App\Modules\Work\WorkRules;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-WRK-01 portal Employee: laporan hari ini, isi dan unggah foto dalam satu formulir, kirim, revisi. Milik orang lain = 404. */
class MyReportController extends Controller
{
    use RespondsWithFeedback, ServesPhotos;

    public function index(Request $request, FormResolver $resolver, WorkRules $rules)
    {
        $employee = $this->employee($request);
        $today = BusinessDate::today();
        $days = collect(range(0, $rules->backdateDays()))->map(fn (int $back) => BusinessDate::now()->subDays($back)->toDateString());
        $date = $days->contains($request->query('date')) ? $request->query('date') : $today;
        $existing = $employee ? WorkReport::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->orderBy('id')->get()->keyBy('template_id') : collect();

        return view('wrk::mine', [
            'employee' => $employee, 'date' => $date, 'days' => $days, 'existing' => $existing,
            'forms' => $employee ? $resolver->for($employee, $date) : collect(),
            'recent' => $employee ? WorkReport::query()->where('employee_id', $employee->id)->with('templateVersion')->orderByDesc('work_date')->orderByDesc('id')->limit(15)->get() : collect(),
        ]);
    }

    public function form(Request $request, FormResolver $resolver)
    {
        $employee = $this->employee($request) ?? abort(404);

        try {
            $date = ShiftRules::date($request->query('date'), 'date');
        } catch (ValidationException) {
            abort(404);
        }

        $templateId = (int) $request->query('template');
        $existing = WorkReport::query()->where('employee_id', $employee->id)->where('template_id', $templateId)->whereDate('work_date', $date)->where('status', '!=', 'rejected')->first();

        if ($existing !== null) {
            return redirect()->route('wrk.mine.show', $existing);
        }

        $row = $resolver->for($employee, $date)->first(fn (array $r) => $r['template']->id === $templateId) ?? abort(404);

        return view('wrk::form', ['report' => null, 'version' => null, 'formVersion' => $row['version']->load('fields'), 'templateId' => $templateId, 'date' => $date, 'links' => collect()]);
    }

    public function show(Request $request, WorkReport $report)
    {
        $this->own($request, $report);
        $report->load(['templateVersion.fields', 'site']);
        $version = $report->current()->load('photos');

        return view('wrk::form', ['report' => $report, 'version' => $version, 'formVersion' => $report->templateVersion, 'templateId' => $report->template_id,
            'date' => $report->work_date->toDateString(), 'links' => $this->links('wrk.mine.photo', $report, $version->photos)]);
    }

    public function store(Request $request, SaveWorkReport $save, RemoveWorkPhotos $remove, AddWorkPhotos $add, SubmitWorkReport $submit): RedirectResponse
    {
        return $this->process($request, null, $save, $remove, $add, $submit);
    }

    public function update(Request $request, WorkReport $report, SaveWorkReport $save, RemoveWorkPhotos $remove, AddWorkPhotos $add, SubmitWorkReport $submit): RedirectResponse
    {
        $this->own($request, $report);

        return $this->process($request, $report, $save, $remove, $add, $submit);
    }

    public function photo(Request $request, WorkReport $report, WorkReportPhoto $photo, AuditLogger $audit)
    {
        $this->own($request, $report);

        return $this->stream($request, $report, $photo, $audit);
    }

    /** Satu formulir: simpan isian, lepas dan tambah foto (tiap berkas sendiri), lalu kirim bila diminta dan tidak ada yang bermasalah. */
    private function process(Request $request, ?WorkReport $report, SaveWorkReport $save, RemoveWorkPhotos $remove, AddWorkPhotos $add, SubmitWorkReport $submit): RedirectResponse
    {
        $data = $request->validate([
            'template_id' => [$report ? 'nullable' : 'required', 'integer'], 'work_date' => [$report ? 'nullable' : 'required', 'string', 'max:10'], 'answers' => ['nullable', 'array', 'max:100'],
            'photos' => ['nullable', 'array', 'max:50'], 'photos.*' => ['array', 'max:50'], 'remove' => ['nullable', 'array', 'max:200'], 'remove.*' => ['integer'],
            'intent' => ['required', 'in:save,submit'], 'key' => ['required', 'string', 'max:80'],
        ]);
        $version = $report ? $this->expectedVersion($request) : null;
        $user = $request->user();
        [$saved, $warnings, $submitErrors, $submitted] = [null, [], [], false];

        $response = $this->act(function () use ($request, $report, $data, $version, $user, $save, $remove, $add, $submit, &$saved, &$warnings, &$submitErrors, &$submitted) {
            $outcome = $save->handle($user, $report, $data, $data['key'].':s', $version);

            if ($outcome === null) {
                return null;
            }

            $saved = $outcome['report'];
            $warnings = array_values($outcome['errors']);

            if (! empty($data['remove'])) {
                $remove->handle($user, $saved, array_map('intval', $data['remove']), $data['key'].':r');
            }

            $files = array_filter((array) $request->file('photos', []));

            if ($files !== []) {
                $warnings = [...$warnings, ...($add->handle($user, $saved->fresh(), $files, $data['key'].':p')['failed'] ?? [])];
            }

            if ($data['intent'] === 'submit' && $warnings === []) {
                try {
                    $submitted = $submit->handle($user, $saved->fresh(), $data['key'].':x') !== null;
                } catch (ValidationException $e) {
                    $submitErrors = $e->errors(); // draf sudah tersimpan; yang kurang ditampilkan pada formulir
                }
            }

            return $saved;
        }, 'wrk::wrk.ui.saved_ok');

        if ($saved === null) {
            return $response;
        }

        $response->setTargetUrl(route('wrk.mine.show', $saved));

        if ($submitted) {
            $response->with('feedback', ['type' => 'success', 'message' => __('wrk::wrk.ui.submitted_ok'), 'id' => 'TRX-'.$saved->id]);
        } elseif ($submitErrors !== []) {
            $response->with('feedback', ['type' => 'info', 'message' => __('wrk::wrk.ui.saved_not_sent'), 'id' => 'TRX-'.$saved->id])->withErrors($submitErrors);
        }

        return $warnings === [] ? $response : $response->with('work_warnings', $warnings);
    }

    private function employee(Request $request): ?Employee
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('WRK.view', new SimulatedResource(['owner_user_id' => $user->id]));

        return Employee::query()->where('user_id', $user->id)->first();
    }

    private function own(Request $request, WorkReport $report): void
    {
        abort_if($report->employee->user_id !== $request->user()->id, 404);
    }
}
