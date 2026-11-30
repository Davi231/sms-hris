<?php

namespace App\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftReader;
use App\Modules\Shift\ShiftRules;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** SHF-004 portal Employee: jadwal TERBIT milik sendiri, 14 hari. */
class MyScheduleController extends Controller
{
    private const DAYS = 14;

    public function show(Request $request, ShiftReader $reader)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('SHF.view', new SimulatedResource(['owner_user_id' => $user->id]));

        try {
            $from = $request->query('from') ? ShiftRules::date($request->query('from'), 'from') : BusinessDate::today();
        } catch (ValidationException) {
            $from = BusinessDate::today();
        }

        $employee = Employee::query()->where('user_id', $user->id)->first();
        $dates = array_map(fn (int $i) => Carbon::parse($from)->addDays($i), range(0, self::DAYS - 1));
        $entries = $employee === null ? collect() : $reader->between($employee->id, $from, end($dates)->toDateString())->keyBy(fn (ShiftEntry $e) => $e->work_date->toDateString());

        return view('shf::mine', [
            'employee' => $employee, 'dates' => $dates, 'entries' => $entries, 'today' => BusinessDate::today(),
            'previous' => Carbon::parse($from)->subDays(self::DAYS)->toDateString(), 'next' => Carbon::parse($from)->addDays(self::DAYS)->toDateString(),
        ]);
    }
}
