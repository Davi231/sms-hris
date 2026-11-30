<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\MyToday;
use App\Modules\Attendance\RecapReader;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftRules;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** ATT portal Employee: clock in/out, riwayat 14 hari, dan koreksi milik sendiri. */
class MyAttendanceController extends Controller
{
    use RespondsWithFeedback;

    private const HISTORY_DAYS = 14;

    public function show(Request $request, MyToday $today, RecapReader $recap)
    {
        $employee = $this->employee($request, 'ATT.view');
        $history = $employee === null ? [] : array_reverse($recap->own($employee->id, BusinessDate::now()->subDays(self::HISTORY_DAYS - 1)->toDateString(), BusinessDate::today())['days']);

        return view('att::mine', [
            'employee' => $employee, 'today' => $employee ? $today->for($employee) : null, 'history' => $history,
            'corrections' => $employee ? AttendanceCorrection::query()->where('employee_id', $employee->id)->orderByDesc('id')->limit(10)->get() : collect(),
        ]);
    }

    public function clock(Request $request, ClockAttendance $clock): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', 'in:in,out'], 'latitude' => ['nullable', 'string', 'max:30'], 'longitude' => ['nullable', 'string', 'max:30'],
            'accuracy' => ['nullable', 'numeric'], 'photo' => ['nullable', 'file', 'max:5120'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $clock->handle($request->user(), $data, $data['key']), 'att::att.ui.clocked_'.$data['type'], route('att.mine'));
    }

    public function correction(Request $request, Parameters $parameters)
    {
        $this->employee($request, 'ATT.submit');

        try {
            $date = ShiftRules::date($request->query('date', BusinessDate::today()), 'date');
        } catch (ValidationException) {
            $date = BusinessDate::today();
        }

        return view('att::my_correction', ['date' => $date, 'evidenceRequired' => (bool) $parameters->get('att.correction_evidence_required')]);
    }

    public function storeCorrection(Request $request, SubmitAttendanceCorrection $submit): RedirectResponse
    {
        $data = $request->validate(['work_date' => ['required', 'date_format:Y-m-d'], 'clock_in' => ['nullable', 'string', 'max:5'], 'clock_out' => ['nullable', 'string', 'max:5'],
            'reason' => ['required', 'string', 'max:500'], 'evidence' => ['nullable', 'file', 'max:5120'], 'key' => ['required', 'string', 'max:100']]);

        // Selalu milik sendiri: employee_id dari formulir tidak pernah dipakai.
        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key']), 'att::att.ui.correction_sent', route('att.mine'));
    }

    private function employee(Request $request, string $permission): ?Employee
    {
        $user = $request->user();
        Gate::forUser($user)->authorize($permission, new SimulatedResource(['owner_user_id' => $user->id]));

        return Employee::query()->where('user_id', $user->id)->first();
    }
}
