<?php

namespace App\Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Asset\Models\Handover;
use App\Modules\Employee\Models\Employee;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: aset yang pernah dan sedang saya pegang. */
class MyAssetController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('AST.view', new SimulatedResource(['owner_user_id' => $user->getKey()]));
        $employee = Employee::query()->where('user_id', $user->getKey())->first();

        return view('ast::mine', ['employee' => $employee, 'rows' => $employee ? Handover::query()->where('employee_id', $employee->id)->with('asset')->orderByRaw('outcome is not null')->orderByDesc('assigned_on')->limit(50)->get() : collect()]);
    }
}
