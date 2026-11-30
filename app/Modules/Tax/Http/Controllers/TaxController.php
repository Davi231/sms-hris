<?php

namespace App\Modules\Tax\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Tax\Actions\ActivateTaxRule;
use App\Modules\Tax\Actions\EnterTaxAmount;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Modules\Tax\Actions\SaveTaxProfile;
use App\Modules\Tax\Actions\SaveTaxRule;
use App\Modules\Tax\Models\TaxProfile;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Tax\Models\TaxRule;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Profil, aturan, hasil per periode, reviu, ekspor, dan pajak milik sendiri. Tidak pernah menampilkan rekening (UX-06). */
class TaxController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $periods = PayrollPeriod::query()->orderByDesc('period_end')->orderByDesc('id')->limit(24)->get();
        $period = $periods->firstWhere('id', (int) $request->query('period')) ?? $periods->first();
        $visible = fn () => $this->scope->employees($user, ['TAX.view'])->select('employees.id');

        return view('tax::index', [
            'periods' => $periods, 'period' => $period,
            'results' => $period ? TaxResult::query()->where('period_id', $period->id)->whereIn('employee_id', $visible())->with(['employee', 'rule'])->orderBy('employee_id')->get() : collect(),
            'profiles' => TaxProfile::query()->whereIn('employee_id', $visible())->orderByDesc('version')->get()->unique('employee_id')->values(),
            'names' => Employee::query()->whereIn('id', $visible())->pluck('full_name', 'id'), 'rules' => TaxRule::query()->orderByDesc('version')->get(),
            'canCalculate' => Gate::forUser($user)->allows('TAX.calculate'), 'canReview' => Gate::forUser($user)->allows('TAX.review'), 'canExport' => Gate::forUser($user)->allows('TAX.export'),
        ]);
    }

    public function export(Request $request, AuditLogger $audit)
    {
        $user = $request->user();
        $period = PayrollPeriod::query()->findOrFail((int) $request->query('period'));
        $rows = TaxResult::query()->where('period_id', $period->id)->whereIn('employee_id', $this->scope->employees($user, ['TAX.export'])->select('employees.id'))->with('employee')->orderBy('employee_id')->get();
        $profiles = TaxProfile::query()->whereIn('employee_id', $rows->pluck('employee_id'))->orderBy('version')->get()->keyBy('employee_id');
        $audit->record('tax.exported', actor: $user, critical: true, metadata: ['period' => $period->id, 'rows' => $rows->count()]);
        $lines = [['employee_number', 'name', 'tax_status', 'tax_number_masked', 'base', 'amount', 'status']];

        foreach ($rows as $r) {
            $p = $profiles->get($r->employee_id);
            $lines[] = [Csv::cell($r->employee->employee_number), Csv::cell($r->employee->full_name), Csv::cell((string) $p?->tax_status), Csv::cell((string) $p?->tax_number_masked), $r->base, $r->amount, $r->status];
        }

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }
            fclose($out);
        }, 'tax-'.$period->code.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function profile(Request $request, SaveTaxProfile $save): RedirectResponse
    {
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], 'tax_status' => ['required', 'string', 'max:20'], 'tax_number' => ['nullable', 'string', 'max:30'], 'effective_from' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'tax::tax.ui.done_ok', route('tax.index'));
    }

    public function rule(Request $request, SaveTaxRule $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('TAX.calculate', new SimulatedResource([]));
        $data = $request->validate(['method' => ['required', 'string'], 'percent' => ['nullable', 'string'], 'note' => ['required', 'string', 'max:500'], 'effective_from' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'tax::tax.ui.done_ok', route('tax.index'));
    }

    public function activate(Request $request, TaxRule $rule, ActivateTaxRule $activate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('TAX.review', new SimulatedResource([]));
        $key = $request->validate(['key' => ['required', 'string', 'max:100']])['key'];

        return $this->act(fn () => $activate->handle($request->user(), $rule, $key), 'tax::tax.ui.done_ok', route('tax.index'));
    }

    public function amount(Request $request, TaxResult $result, EnterTaxAmount $enter): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'string', 'max:20'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $enter->handle($request->user(), $result, $data['amount'], $data['reason'], $data['key']), 'tax::tax.ui.done_ok', route('tax.index', ['period' => $result->period_id]));
    }

    public function review(Request $request, ReviewTaxPeriod $review): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $review->handle($request->user(), (int) $data['period'], $data['key']), 'tax::tax.ui.done_ok', route('tax.index', ['period' => $data['period']]));
    }

    public function mine(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        $published = PayrollPeriod::query()->whereNotNull('published_at')->orderByDesc('period_end')->get()->keyBy('id');

        return view('tax::mine', ['periods' => $published,
            'rows' => $employee ? TaxResult::query()->where('employee_id', $employee->id)->whereIn('period_id', $published->keys())->get()->sortByDesc('period_id') : collect()]);
    }
}
