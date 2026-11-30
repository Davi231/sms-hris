<?php

namespace Tests\Concurrency;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Actions\ValidateParameter;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Actions\AssignFormTemplate;
use App\Modules\Form\Actions\CreateFormTemplate;
use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Form\Actions\StartFormDraft;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CalculateKpi;
use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\Actions\RetireKpiTemplate;
use App\Modules\Kpi\Actions\SaveKpiInput;
use App\Modules\Kpi\Actions\SubmitKpi;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Organization\Actions\SavePositionChange;
use App\Modules\Organization\Actions\SaveSupervisorChange;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\ExportOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Performance\Actions\CreateReviews;
use App\Modules\Performance\Actions\PublishReview;
use App\Modules\Performance\Actions\ReviseReview;
use App\Modules\Performance\Actions\SaveAssessment;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftEntry;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\Models\Site;
use App\Modules\Work\Actions\AddWorkPhotos;
use App\Modules\Work\Actions\SaveWorkReport;
use App\Modules\Work\Actions\SubmitWorkReport;
use App\Modules\Work\Models\WorkReport;
use App\Support\Approval\ApprovalEngine;
use Tests\Support\AttendanceFixtures;
use Tests\Support\SiteFixtures;
use Tests\Support\WorkFixtures;

/** Satu pekerjaan proses anak = satu Action sungguhan, dengan data yang disiapkan skenario. */
final class Operations
{
    /** @param array<string, mixed> $job */
    public function run(array $job, string $key): mixed
    {
        $user = User::findOrFail($job['user']);

        return match ($job['op']) {
            'decide' => app(ApprovalEngine::class)->decide(ApprovalRequest::findOrFail($job['approval']), $user, $job['decision'], 'Uji bersamaan', $key),
            'org-submit' => app(SubmitOrgChange::class)->handle($user, $job['model']::findOrFail($job['change']), $key),
            'unit-save' => app(SaveUnitChange::class)->handle($user, OrgUnit::findOrFail($job['unit']), $job['data'], $key),
            'position-save' => app(SavePositionChange::class)->handle($user, OrgPosition::findOrFail($job['position']), $job['data'], $key),
            'parameter-validate' => app(ValidateParameter::class)->handle($user, SystemParameter::findOrFail($job['parameter']), $key),
            'form-create' => app(CreateFormTemplate::class)->handle($user, $job['data'], $key),
            'form-draft' => app(StartFormDraft::class)->handle($user, FormTemplate::findOrFail($job['template']), $key),
            'form-field' => app(SaveFormField::class)->handle($user, FormTemplateVersion::findOrFail($job['version']), null, $job['data'], $key),
            'form-publish' => app(PublishFormVersion::class)->handle($user, FormTemplateVersion::findOrFail($job['version']), ['effective_from' => $job['from'], 'note' => 'Uji bersamaan'], $key),
            'form-assign' => app(AssignFormTemplate::class)->handle($user, FormTemplate::findOrFail($job['template']), $job['data'], $key),
            'supervisor' => app(SaveSupervisorChange::class)->handle($user, $job['data'], $key),
            'employee-create' => app(CreateEmployee::class)->handle($user, $job['data'], $job['employment'], $key),
            'employee-change' => app(SubmitSensitiveChange::class)->handle($user, Employee::findOrFail($job['employee']), 'identity', ['full_name' => $job['name']], 'Uji bersamaan', $key),
            'quota-submit' => app(SubmitQuota::class)->handle($user, ProjectQuota::findOrFail($job['quota']), $key),
            'quota' => app(SaveQuota::class)->handle($user, Project::findOrFail($job['project']), $job['position'], $job['site'], $job['quota'], $job['from'], null, $key),
            'place' => app(PlaceEmployee::class)->handle($user, $job['data'], $key),
            'manpower-submit' => app(SubmitManpowerRequest::class)->handle($user, ManpowerRequest::findOrFail($job['request']), $key),
            'geofence' => app(PublishGeofence::class)->handle($user, Site::findOrFail($job['site']), SiteFixtures::fence($job['data']), $key),
            'parameter' => app(SaveParameterDraft::class)->handle($user, $job['parameter'], $job['value'], $job['from'], 'Uji bersamaan', $key),
            'calendar' => app(SaveCalendarException::class)->handle($user, null, $job['data'], $key),
            'shift-draft' => app(SaveShiftEntry::class)->handle($user, $job['data'], $key),
            'shift-correction' => app(SubmitShiftCorrection::class)->handle($user, ['from' => $job['date'], 'to' => $job['date'], 'employee_id' => $job['employee']], 'Uji bersamaan', $key),
            'clock' => app(ClockAttendance::class)->handle($user, ['type' => 'in'] + AttendanceFixtures::INSIDE, $key),
            'att-correction' => app(SubmitAttendanceCorrection::class)->handle($user, ['work_date' => $job['date'], 'clock_in' => '08:00', 'clock_out' => '16:00', 'reason' => 'Uji bersamaan', 'evidence' => AttendanceFixtures::selfie('bukti.jpg')], $key),
            'leave' => app(SubmitLeaveRequest::class)->handle($user, null, ['leave_type_id' => $job['type'], 'start_date' => $job['from'], 'end_date' => $job['to'], 'reason' => 'Uji bersamaan', 'employee_id' => $job['employee']], $key),
            'overtime' => app(SubmitOvertime::class)->handle($user, null, ['work_date' => $job['date'], 'start_time' => $job['from'], 'end_time' => $job['to'], 'reason' => 'Uji bersamaan'], $key),
            'ot-verify' => app(VerifyOvertime::class)->handle($user, OvertimeRequest::findOrFail($job['request']), 'verify', 0, null, $key, $job['version']),
            'ot-withdraw' => app(CancelOvertime::class)->handle($user, OvertimeRequest::findOrFail($job['request']), 'Uji bersamaan', $key),
            'ot-export' => app(ExportOvertime::class)->handle($user, ['from' => $job['from'], 'to' => $job['to']], $key),
            'wrk-save' => app(SaveWorkReport::class)->handle($user, isset($job['report']) ? WorkReport::findOrFail($job['report']) : null, $job['data'], $key),
            'wrk-photos' => app(AddWorkPhotos::class)->handle($user, WorkReport::findOrFail($job['report']), ['foto' => array_map(fn (int $w) => WorkFixtures::photo($w), $job['widths'])], $key),
            'wrk-submit' => app(SubmitWorkReport::class)->handle($user, WorkReport::findOrFail($job['report']), $key),
            'kpi-assign' => app(AssignKpi::class)->handle($user, $job['data'], $key),
            'kpi-input' => app(SaveKpiInput::class)->handle($user, $kpi = KpiAssessment::findOrFail($job['assessment']), KpiIndicator::findOrFail($job['indicator']), $job['data'], $key),
            'kpi-calculate' => app(CalculateKpi::class)->handle($user, KpiAssessment::findOrFail($job['assessment']), $key),
            'kpi-submit' => app(SubmitKpi::class)->handle($user, KpiAssessment::findOrFail($job['assessment']), $key),
            'kpi-reopen' => app(ReopenKpi::class)->handle($user, KpiAssessment::findOrFail($job['assessment']), 'Uji bersamaan', $key),
            'kpi-retire' => app(RetireKpiTemplate::class)->handle($user, KpiTemplate::findOrFail($job['template']), 'Uji bersamaan', $key),
            'per-create' => app(CreateReviews::class)->handle($user, ['assessment_ids' => [$job['assessment']]], $key),
            'per-assess' => app(SaveAssessment::class)->handle($user, PerformanceReview::findOrFail($job['review']), ['manual_score' => '80', 'manual_reason' => 'Uji bersamaan'], true, $key),
            'per-publish' => app(PublishReview::class)->handle($user, PerformanceReview::findOrFail($job['review']), $key),
            'per-revise' => app(ReviseReview::class)->handle($user, PerformanceReview::findOrFail($job['review']), 'Uji bersamaan', $key),
        };
    }
}
