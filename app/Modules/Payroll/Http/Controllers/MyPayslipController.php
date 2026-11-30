<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayslipText;
use App\Support\Audit\AuditLogger;
use App\Support\Documents\SimplePdf;
use Illuminate\Http\Request;

/** UX-05: slip milik sendiri dan hanya sesudah dipublikasikan; milik orang lain = 404. */
class MyPayslipController extends Controller
{
    public function index(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        $rows = $employee ? PayResult::query()->where('employee_id', $employee->id)->where('status', 'ok')->whereIn('period_id', PayrollPeriod::query()->whereNotNull('published_at')->select('id'))->with('period')->orderByDesc('period_id')->get() : collect();

        return view('pay::mine', ['rows' => $rows]);
    }

    public function show(Request $request, PayResult $result)
    {
        $this->own($request, $result);

        return view('pay::mine_show', ['result' => $result]);
    }

    public function download(Request $request, PayResult $result, AuditLogger $audit)
    {
        $this->own($request, $result);
        $audit->record('payroll.slip.downloaded', actor: $request->user(), object: $result, critical: true);

        return response(SimplePdf::make(PayslipText::make($result)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="slip-'.$result->period->code.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function own(Request $request, PayResult $result): void
    {
        abort_if($result->employee->user_id !== $request->user()->id || $result->status !== 'ok' || $result->period->published_at === null, 404);
    }
}
