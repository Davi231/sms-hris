<?php

namespace App\Modules\Kpi\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\Models\KpiAssessment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * UI-KPI-01 portal Employee: indikator, bobot, dan target milik sendiri. Aktual dan skor TIDAK dikirim ke tampilan;
 * baru terlihat setelah dipublikasikan di PER (PER-003).
 */
class MyKpiController extends Controller
{
    public function index(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->getKey())->first();

        return view('kpi::mine', [
            'employee' => $employee,
            'rows' => $employee ? KpiAssessment::query()->where('employee_id', $employee->id)->where('status', '!=', 'cancelled')->with('templateVersion.indicators')->orderByDesc('period')->limit(24)->get() : collect(),
        ]);
    }

    public function show(Request $request, KpiAssessment $assessment)
    {
        $user = $request->user();
        abort_if($assessment->employee->user_id !== $user->getKey() || $assessment->getAttribute('status') === 'cancelled', 404);
        Gate::forUser($user)->authorize('KPI.view', $assessment);
        $assessment->load('templateVersion.indicators');

        return view('kpi::mine_show', ['assessment' => $assessment, 'targets' => $assessment->effectiveTargets()]);
    }
}
