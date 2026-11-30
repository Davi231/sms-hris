<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\SaveAttendancePolicy;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Config\Parameters;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** CFG-002 kebijakan absensi: selfie per site (berversi) dan nilai umum yang berlaku (diubah lewat Konfigurasi). */
class PolicyController extends Controller
{
    use RespondsWithFeedback;

    private const GENERAL = ['att.clock_in_open_minutes', 'att.clock_out_grace_minutes', 'att.late_tolerance_minutes', 'att.outside_radius', 'att.max_accuracy_m', 'att.correction_evidence_required'];

    public function __construct(private readonly ShiftAccess $access) {}

    public function index(Request $request, Parameters $parameters)
    {
        $user = $request->user();
        $sites = Site::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Site $s) => $this->access->allowsAny($user, [...AttendanceAccess::VIEW, ...AttendanceAccess::CONFIGURE], $this->access->siteSubject($s->id)))->values();

        return view('att::policies', [
            'sites' => $sites, 'versions' => AttendancePolicy::query()->whereIn('site_id', $sites->pluck('id'))->orderBy('version')->get()->groupBy('site_id'),
            'editable' => $sites->mapWithKeys(fn (Site $s) => [$s->id => $this->access->allowsAny($user, AttendanceAccess::CONFIGURE, $this->access->siteSubject($s->id))])->all(),
            'general' => collect(self::GENERAL)->mapWithKeys(fn (string $key) => [$key => $parameters->get($key)])->all(),
        ]);
    }

    public function store(Request $request, SaveAttendancePolicy $save): RedirectResponse
    {
        $site = (int) $request->input('site_id');
        $this->access->authorizeAny($request->user(), AttendanceAccess::CONFIGURE, $this->access->siteSubject($site));
        $data = $request->validate(['site_id' => ['required', 'integer'], 'selfie_required' => ['required', 'boolean'], 'effective_from' => ['required', 'string', 'max:10'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $site, (bool) $data['selfie_required'], $data['effective_from'], $data['reason'], $data['key'], $version), 'att::att.ui.saved_ok', route('att.policies'));
    }
}
