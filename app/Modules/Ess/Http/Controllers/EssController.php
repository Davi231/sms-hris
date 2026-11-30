<?php

namespace App\Modules\Ess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Ess\MyActivity;
use App\Modules\Ess\MyDocuments;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: hanya data milik sendiri; tidak ada parameter ID karyawan yang bisa diganti. */
class EssController extends Controller
{
    public function activity(Request $request, MyActivity $activity)
    {
        $employee = $this->own($request);

        return view('ess::activity', ['employee' => $employee, 'links' => $activity->links($request->user()), 'sections' => $employee ? $activity->sections($request->user(), $employee) : []]);
    }

    public function documents(Request $request, MyDocuments $documents)
    {
        $employee = $this->own($request);

        return view('ess::documents', ['employee' => $employee, 'sections' => $employee ? $documents->sections($request->user(), $employee) : []]);
    }

    private function own(Request $request): ?Employee
    {
        Gate::forUser($request->user())->authorize('ESS.view', new SimulatedResource(['owner_user_id' => $request->user()->getKey()]));

        return Employee::query()->where('user_id', $request->user()->getKey())->first();
    }
}
