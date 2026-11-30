<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftReader;
use App\Modules\Shift\ShiftRules;
use App\Modules\Shift\ShiftScope;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/** ATT-003 Management: daftar permintaan, rincian untuk peninjau, dan pengajuan atas nama karyawan. */
class CorrectionController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftAccess $access) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['in_review', 'approved', 'rejected', 'returned', 'cancelled'], true) ? $request->query('status') : '';
        $rows = $this->scope->apply(AttendanceCorrection::query(), $request->user(), ['ATT.view', 'ATT.review', 'ATT.correct', 'ATT.manage'])->with(['employee', 'site'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('att::corrections', ['rows' => $rows, 'status' => $status, 'canCreate' => Access::allows('ATT.correct') || Access::allows('ATT.manage')]);
    }

    public function create(Request $request, ShiftReader $shifts)
    {
        $number = trim((string) $request->query('number', ''));
        try {
            $date = ShiftRules::date($request->query('date', BusinessDate::today()), 'date');
        } catch (ValidationException) {
            $date = BusinessDate::today();
        }

        $employee = null;
        if ($number !== '') {
            // Di luar akses tidak dibedakan dari nomor yang tidak ada.
            $employee = Employee::query()->where('employee_number', $number)
                ->whereIn('id', $this->scope->placements($request->user(), AttendanceAccess::CORRECT)->covering($date)->select('assignments.employee_id'))->first();
        }

        return view('att::correction_form', [
            'number' => $number, 'date' => $date, 'employee' => $employee, 'unknown' => $number !== '' && $employee === null,
            'shift' => $employee ? $shifts->on($employee->id, $date) : null,
            'record' => $employee ? AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first() : null,
        ]);
    }

    public function store(Request $request, SubmitAttendanceCorrection $submit): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'work_date' => ['required', 'date_format:Y-m-d'], 'clock_in' => ['nullable', 'string', 'max:5'],
            'clock_out' => ['nullable', 'string', 'max:5'], 'reason' => ['required', 'string', 'max:500'], 'evidence' => ['nullable', 'file', 'max:5120'], 'key' => ['required', 'string', 'max:100']]);

        // Di luar scope tetap 404 (bukan pesan penolakan pada halaman).
        $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $data['employee_id'])->covering($data['work_date'])->first();

        if ($placement !== null) {
            $this->access->authorizeAny($request->user(), AttendanceAccess::CORRECT, $placement);
        }

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key']), 'att::att.ui.correction_sent', route('att.corrections'));
    }

    public function show(Request $request, AttendanceCorrection $correction)
    {
        $this->access->authorizeAny($request->user(), ['ATT.view', 'ATT.review'], $correction);
        $correction->load(['employee', 'site', 'project']);

        return view('att::correction_show', [
            'correction' => $correction,
            'record' => AttendanceRecord::query()->where('employee_id', $correction->employee_id)->whereDate('work_date', $correction->work_date)->first(),
            'evidence' => $correction->evidence_path ? URL::temporarySignedRoute('att.corrections.evidence', now()->addMinutes(FileController::MINUTES), ['correction' => $correction->id]) : null,
        ]);
    }
}
