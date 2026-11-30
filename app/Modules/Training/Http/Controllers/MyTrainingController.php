<?php

namespace App\Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Training\Models\Certificate;
use App\Modules\Training\Models\Participant;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: pelatihan dan sertifikat milik sendiri. */
class MyTrainingController extends Controller
{
    use ServesCertificates;

    public function index(Request $request, Parameters $parameters)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('TRN.view', new SimulatedResource(['owner_user_id' => $user->getKey()]));
        $employee = Employee::query()->where('user_id', $user->getKey())->first();

        return view('trn::mine', ['employee' => $employee, 'days' => (int) $parameters->get('trn.expiry_reminder_days'),
            'participations' => $employee ? Participant::query()->where('employee_id', $employee->id)->with('session.course')->orderByDesc('id')->limit(30)->get() : collect(),
            'certificates' => $employee ? Certificate::query()->where('employee_id', $employee->id)->with('course')->orderByDesc('issued_on')->get() : collect()]);
    }

    public function download(Request $request, Certificate $certificate, AuditLogger $audit)
    {
        abort_unless((int) $certificate->employee->user_id === (int) $request->user()->getKey(), 404);
        Gate::forUser($request->user())->authorize('TRN.view', new SimulatedResource(['owner_user_id' => $request->user()->getKey()]));

        return $this->serve($request->user(), $certificate, $audit);
    }
}
