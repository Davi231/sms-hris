<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\EmployeeBankReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\ProgressPayroll;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\Models\SalaryStructure;
use App\Modules\Payroll\PayRules;
use App\Modules\Payroll\PayslipText;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Management payroll. Nominal hanya untuk pemegang grant field gaji; rekening hanya pada ekspor bank oleh pembayar berizin. */
class PayrollController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly PayRules $rules) {}

    public function index(Request $request, AccessEvaluator $evaluator)
    {
        $user = $request->user();
        $batches = [];
        $all = false;

        foreach ($evaluator->grantsFor($user, 'PAY.view') as $grant) {
            foreach ($grant->scopes as $scope) {
                $all = $all || $scope['type'] === ScopeType::Company;

                if ($scope['type'] === ScopeType::Resource && ($scope['resource_type'] ?? '') === 'batch') {
                    $batches[] = $scope['ref'];
                }
            }
        }

        return view('pay::index', [
            'periods' => PayrollPeriod::query()->when(! $all, fn ($q) => $q->whereIn('id', $batches))->orderByDesc('period_end')->orderByDesc('id')->paginate(20),
            'canCreate' => Gate::forUser($user)->allows('PAY.calculate', new SimulatedResource([])), 'canAdjust' => Gate::forUser($user)->allows('PAY.adjust', new SimulatedResource([])),
            'sources' => PayrollPeriod::query()->where('type', 'regular')->whereIn('status', PayrollPeriod::FINAL)->orderByDesc('period_end')->get(),
        ]);
    }

    public function show(Request $request, PayrollPeriod $period)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PAY.view', $period);
        $salary = $this->rules->field($user, 'PAY.view', $period);
        $status = $period->getAttribute('status');
        $subject = new SimulatedResource($period->scopeAttributes());
        $payer = Gate::forUser($user)->allows('PAY.payment', $subject) && $this->rules->mayHandlePayment($user, $period);
        $exported = Payment::query()->where('period_id', $period->id)->where('status', 'pending')->whereNotNull('exported_at')->exists();

        return view('pay::show', [
            'period' => $period, 'salary' => $salary,
            'results' => $period->results()->with('employee')->get(),
            'adjustments' => PayAdjustment::query()->where('period_id', $period->id)->whereNull('removed_at')->with('employee')->orderBy('id')->get(),
            'payments' => Payment::query()->where('period_id', $period->id)->with('employee')->orderBy('id')->get(),
            'steps' => collect(ProgressPayroll::STEPS)->filter(fn (array $s, string $name) => in_array($status, $s[1], true) && ($name !== 'publish' || $period->published_at === null) && Gate::forUser($user)->allows($s[0], $subject)
                && (! in_array($name, ['prepare', 'void_export'], true) || $this->rules->mayHandlePayment($user, $period)) && ($name !== 'void_export' || $exported))->keys(),
            'exported' => $exported,
            'canAdjust' => in_array($status, ['open', 'cutoff', 'calculated', 'reviewed'], true) && Gate::forUser($user)->allows('PAY.adjust', $period) && $this->rules->field($user, 'PAY.adjust', $period, 'employee.salary', 'edit'),
            'canDecide' => $status === 'in_review' && $salary && Gate::forUser($user)->allows('PAY.approve', $period) && ! in_array((int) $user->getKey(), $this->rules->makers($period), true),
            'payer' => $payer, 'canExportBank' => $payer && $status === 'payment_pending' && $this->rules->field($user, 'PAY.payment', $period, 'employee.bank_account'),
        ]);
    }

    /** Struktur gaji: izin, scope karyawan itu, dan field gaji harus dari satu penugasan. Di luar jangkauan sama dengan tidak ada (404). */
    public function salaries(Request $request, EmployeeRecordScope $records)
    {
        $user = $request->user();
        abort_unless($this->rules->holdsField($user, 'PAY.view'), 403);
        $number = is_string($request->query('number')) ? strtoupper(trim($request->query('number'))) : '';
        $employee = null;

        if ($number !== '') {
            $employee = Employee::query()->where('employee_number', $number)->first();
            abort_unless($employee !== null && $this->rules->field($user, 'PAY.view', $records->subject($employee)), 404);
        }

        return view('pay::salaries', ['number' => $number, 'employee' => $employee,
            'history' => $employee ? SalaryStructure::query()->where('employee_id', $employee->id)->orderByDesc('version')->get() : collect(),
            'canEdit' => Gate::forUser($user)->allows('PAY.adjust', new SimulatedResource([])) && $this->rules->field($user, 'PAY.adjust', new SimulatedResource([]), 'employee.salary', 'edit')]);
    }

    public function saveSalary(Request $request, SaveSalaryStructure $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PAY.adjust', new SimulatedResource([]));
        $data = $request->validate(['employee_number' => ['required', 'string', 'max:30'], 'effective_from' => ['required', 'string'], 'components' => ['required', 'string', 'max:5000'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'pay::pay.ui.done_ok', route('pay.salaries', ['number' => $data['employee_number']]));
    }

    public function store(Request $request, CreatePayrollPeriod $create): RedirectResponse
    {
        $data = $request->validate(['month' => ['nullable', 'string'], 'start' => ['nullable', 'string'], 'end' => ['nullable', 'string'], 'source_id' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $create->handle($request->user(), $data, $data['key']), 'pay::pay.ui.done_ok', route('pay.index'));
    }

    public function step(Request $request, PayrollPeriod $period, string $step, ProgressPayroll $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(ProgressPayroll::STEPS[$step][0], new SimulatedResource($period->scopeAttributes()));
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $period, $step, $data['reason'] ?? null, $data['key']), 'pay::pay.ui.done_ok', route('pay.show', $period));
    }

    public function adjust(Request $request, PayrollPeriod $period, SavePayAdjustment $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PAY.adjust', $period);
        $data = $request->validate(['employee_number' => ['nullable', 'string'], 'code' => ['nullable', 'string'], 'name' => ['nullable', 'string'], 'kind' => ['nullable', 'string'], 'amount' => ['nullable', 'string'], 'taxable' => ['nullable'], 'reason' => ['nullable', 'string', 'max:500'], 'remove' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), $period, $data, $data['key']), 'pay::pay.ui.done_ok', route('pay.show', $period));
    }

    public function decide(Request $request, PayrollPeriod $period, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('PAY.approve', $period);
        abort_unless($this->rules->field($request->user(), 'PAY.view', $period), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $approval = ApprovalRequest::query()->where('subject_type', PayrollPeriod::class)->where('subject_id', $period->id)->where('status', 'in_review')->firstOrFail();

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'pay.decide.'.$data['key']), 'pay::pay.ui.done_ok', route('pay.show', $period));
    }

    public function pay(Request $request, PayrollPeriod $period, RecordPayment $record): RedirectResponse
    {
        $data = $request->validate(['payments' => ['required', 'array'], 'payments.*' => ['integer'], 'bank_reference' => ['required', 'string', 'max:100'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $record->handle($request->user(), $period, array_map('intval', $data['payments']), $data['bank_reference'], $data['key']), 'pay::pay.ui.done_ok', route('pay.show', $period));
    }

    /** PAY-006: ekspor bank terbatas. Mengunduh ulang memberi referensi yang sama. */
    public function bank(Request $request, PayrollPeriod $period, EmployeeBankReader $banks, AuditLogger $audit)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PAY.payment', new SimulatedResource($period->scopeAttributes()));
        abort_unless($this->rules->field($user, 'PAY.payment', $period, 'employee.bank_account'), 403);
        abort_unless($this->rules->mayHandlePayment($user, $period), 403);
        // Baris ditandai diunduh dalam kunci periode, sehingga tidak berpacu dengan buka kembali.
        $rows = DB::transaction(function () use ($period, $user) {
            abort_unless(PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id)->getAttribute('status') === 'payment_pending', 404);
            $rows = Payment::query()->where('period_id', $period->id)->where('status', 'pending')->with('employee')->orderBy('id')->get();
            Payment::query()->whereKey($rows->modelKeys())->whereNull('exported_at')->update(['exported_at' => now(), 'exported_by' => $user->getKey()]);

            return $rows;
        });
        $lines = [['reference', 'employee_number', 'name', 'bank', 'account_number', 'account_holder', 'amount']];

        foreach ($rows as $p) {
            $account = $banks->activeOn($p->employee_id, BusinessDate::now());
            $lines[] = [$p->reference, Csv::cell($p->employee->employee_number), Csv::cell($p->employee->full_name), Csv::cell((string) $account?->bank_name), $account ? "'".$account->accountNumber() : 'BELUM ADA REKENING', Csv::cell((string) $account?->account_holder), $p->amount];
        }

        $audit->record('payroll.bank.exported', actor: $user, object: $period, critical: true, metadata: ['rows' => $rows->count()]);

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }
            fclose($out);
        }, 'bank-'.$period->code.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function slip(Request $request, PayrollPeriod $period, PayResult $result, AuditLogger $audit)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('PAY.view', $period);
        abort_if($result->period_id !== $period->id, 404);
        abort_unless($this->rules->field($user, 'PAY.view', $period), 403);
        $audit->record('payroll.slip.viewed', actor: $user, object: $result, critical: true);

        return view('pay::slip', ['period' => $period, 'result' => $result, 'text' => PayslipText::make($result)]);
    }
}
