<?php

namespace App\Modules\Offboarding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: status proses keluar milik sendiri (selama akun masih aktif). */
class MyOffboardingController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OFF.view', new SimulatedResource(['owner_user_id' => $user->getKey()]));
        $employee = Employee::query()->where('user_id', $user->getKey())->first();

        return view('off::mine', ['case' => $employee ? OffboardingCase::query()->where('employee_id', $employee->id)->whereNotIn('status', ['draft', 'cancelled', 'rejected'])->with('items')->latest('id')->first() : null]);
    }
}
