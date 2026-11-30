<?php

use App\Modules\Approval\Actions\ActivateWorkflow;
use App\Modules\Approval\Actions\CreateDelegation;
use App\Modules\Approval\Actions\RevokeDelegation;
use App\Modules\Approval\Actions\SaveWorkflowDraft;
use App\Modules\Assessment\Actions\AssignAssessment;
use App\Modules\Assessment\Actions\DecideAssessment;
use App\Modules\Assessment\Actions\ReopenAssessment;
use App\Modules\Assessment\Actions\RetireAssessmentTemplate;
use App\Modules\Assessment\Actions\SaveAssessment as SaveCandidateAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentTemplate;
use App\Modules\Asset\Actions\AdjustStock;
use App\Modules\Asset\Actions\HandOverAsset;
use App\Modules\Asset\Actions\ProgressAsset;
use App\Modules\Asset\Actions\ReturnAsset;
use App\Modules\Asset\Actions\SaveAsset;
use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Attendance\Actions\ApplyAttendanceImport;
use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\ReviewAttendance;
use App\Modules\Attendance\Actions\SaveAttendancePolicy;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Auth\Actions\ActivateUser;
use App\Modules\Auth\Actions\CreateUser;
use App\Modules\Auth\Actions\DeactivateUser;
use App\Modules\Auth\Actions\ResetUserPassword;
use App\Modules\Benefit\Actions\SaveBenefitProgram;
use App\Modules\Benefit\Actions\SaveEnrollment;
use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Billing\Actions\ProgressInvoice;
use App\Modules\Billing\Actions\SaveRate;
use App\Modules\Career\Actions\SaveProfile;
use App\Modules\Career\Actions\SubmitApplication;
use App\Modules\Career\Actions\WithdrawApplication;
use App\Modules\Client\Actions\ActivateClient;
use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Client\Actions\RequestClosureOverride;
use App\Modules\Client\Actions\SaveClient;
use App\Modules\Client\Actions\SaveClientContact;
use App\Modules\ClientPortal\Actions\RespondFeedback;
use App\Modules\ClientPortal\Actions\SubmitFeedback;
use App\Modules\Config\Actions\ApplyParameterImport;
use App\Modules\Config\Actions\PublishParameter;
use App\Modules\Config\Actions\ReturnParameter;
use App\Modules\Config\Actions\RollbackParameter;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Actions\ValidateParameter;
use App\Modules\Contract\Actions\GenerateContracts;
use App\Modules\Contract\Actions\ProgressContract;
use App\Modules\Contract\Actions\SaveContractTemplate;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\Actions\SubmitContractTemplate;
use App\Modules\Document\Actions\ArchiveDocument;
use App\Modules\Document\Actions\FinalizeDocument;
use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Actions\UploadNewVersion;
use App\Modules\Employee\Actions\ActivateEmployee;
use App\Modules\Employee\Actions\ApplyEmployeeImport;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Form\Actions\AssignFormTemplate;
use App\Modules\Form\Actions\CreateFormTemplate;
use App\Modules\Form\Actions\DiscardFormDraft;
use App\Modules\Form\Actions\EndFormAssignment;
use App\Modules\Form\Actions\MoveFormField;
use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\RemoveFormField;
use App\Modules\Form\Actions\RetireFormTemplate;
use App\Modules\Form\Actions\SaveFormDraft;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Form\Actions\StartFormDraft;
use App\Modules\Helpdesk\Actions\AssignTicket;
use App\Modules\Helpdesk\Actions\CreateTicket;
use App\Modules\Helpdesk\Actions\ProgressTicket;
use App\Modules\Helpdesk\Actions\ReplyTicket;
use App\Modules\Helpdesk\Actions\SaveTicketCategory;
use App\Modules\Kpi\Actions\ActivateKpiVersion;
use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CalculateKpi;
use App\Modules\Kpi\Actions\CancelKpiAssessment;
use App\Modules\Kpi\Actions\ChangeKpiTarget;
use App\Modules\Kpi\Actions\CreateKpiTemplate;
use App\Modules\Kpi\Actions\DiscardKpiDraft;
use App\Modules\Kpi\Actions\RemoveKpiIndicator;
use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\Actions\RetireKpiTemplate;
use App\Modules\Kpi\Actions\SaveKpiDraft;
use App\Modules\Kpi\Actions\SaveKpiIndicator;
use App\Modules\Kpi\Actions\SaveKpiInput;
use App\Modules\Kpi\Actions\StartKpiDraft;
use App\Modules\Kpi\Actions\SubmitKpi;
use App\Modules\Leave\Actions\AdjustLeaveBalance;
use App\Modules\Leave\Actions\CancelLeaveRequest;
use App\Modules\Leave\Actions\DeactivateLeaveType;
use App\Modules\Leave\Actions\GrantLeaveBalance;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Manpower\Actions\CancelManpowerRequest;
use App\Modules\Manpower\Actions\CloseManpowerRequest;
use App\Modules\Manpower\Actions\CreateReplacement;
use App\Modules\Manpower\Actions\LinkFill;
use App\Modules\Manpower\Actions\SaveManpowerRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Manpower\Actions\UnlinkFill;
use App\Modules\Offboarding\Actions\ProgressOffboarding;
use App\Modules\Offboarding\Actions\SubmitOffboarding;
use App\Modules\Onboarding\Actions\CreateOnboarding;
use App\Modules\Onboarding\Actions\ProgressOnboarding;
use App\Modules\Onboarding\Actions\SaveRequirements;
use App\Modules\Onboarding\Actions\UpdateOnboardingItem;
use App\Modules\Organization\Actions\SavePositionChange;
use App\Modules\Organization\Actions\SaveSupervisorChange;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\ExportOvertime;
use App\Modules\Overtime\Actions\RealizeOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\ProgressPayroll;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Performance\Actions\CreateReviews;
use App\Modules\Performance\Actions\PublishReview;
use App\Modules\Performance\Actions\ReviseReview;
use App\Modules\Performance\Actions\SaveAssessment;
use App\Modules\Performance\Actions\SubmitReview;
use App\Modules\Project\Actions\CloseProject;
use App\Modules\Project\Actions\LinkProjectSite;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\StartClosing;
use App\Modules\Project\Actions\SubmitProject;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Rbac\Actions\ActivateRoleVersion;
use App\Modules\Rbac\Actions\ApproveAssignment;
use App\Modules\Rbac\Actions\AssignRole;
use App\Modules\Rbac\Actions\RejectAssignment;
use App\Modules\Rbac\Actions\ReviewRoleVersion;
use App\Modules\Rbac\Actions\RevokeAssignment;
use App\Modules\Rbac\Actions\RevokeRole;
use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\HireCandidate;
use App\Modules\Recruitment\Actions\MoveCandidate;
use App\Modules\Recruitment\Actions\RecordInterview;
use App\Modules\Recruitment\Actions\RejectCandidate;
use App\Modules\Recruitment\Actions\ReopenCandidate;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Actions\SaveOffer;
use App\Modules\Recruitment\Actions\SaveStages;
use App\Modules\Recruitment\Actions\SaveVacancy;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitOffer;
use App\Modules\Recruitment\Actions\SubmitVacancy;
use App\Modules\Reimbursement\Actions\CancelClaim;
use App\Modules\Reimbursement\Actions\ProgressClaim;
use App\Modules\Reimbursement\Actions\SaveClaimCategory;
use App\Modules\Reimbursement\Actions\SubmitClaim;
use App\Modules\Report\Actions\RequestReportExport;
use App\Modules\Shift\Actions\ApplyShiftBulk;
use App\Modules\Shift\Actions\ApplyShiftImport;
use App\Modules\Shift\Actions\DeactivateCalendarException;
use App\Modules\Shift\Actions\DeactivateShiftPattern;
use App\Modules\Shift\Actions\DeactivateShiftTemplate;
use App\Modules\Shift\Actions\DiscardShiftDraft;
use App\Modules\Shift\Actions\PublishShifts;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftEntry;
use App\Modules\Shift\Actions\SaveShiftPattern;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Site\Actions\ActivateSite;
use App\Modules\Site\Actions\DeactivateSite;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\Actions\SaveRegion;
use App\Modules\Site\Actions\SaveSite;
use App\Modules\Tax\Actions\ActivateTaxRule;
use App\Modules\Tax\Actions\EnterTaxAmount;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Modules\Tax\Actions\SaveTaxProfile;
use App\Modules\Tax\Actions\SaveTaxRule;
use App\Modules\Training\Actions\AssignParticipants;
use App\Modules\Training\Actions\IssueCertificate;
use App\Modules\Training\Actions\RecordCompletion;
use App\Modules\Training\Actions\SaveCourse;
use App\Modules\Training\Actions\ScheduleSession;
use App\Modules\Work\Actions\AddWorkPhotos;
use App\Modules\Work\Actions\RemoveWorkPhotos;
use App\Modules\Work\Actions\SaveWorkReport;
use App\Modules\Work\Actions\SubmitWorkReport;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Tests\Support\FakeIdempotentAction;
use Tests\Support\FakeOtherIdempotentAction;

/*
| GUARD 6 — Aksi Idempotent yang dipanggil dua kali dengan kunci sama
| menghasilkan satu efek (PRD aturan 6).
|
| PERLU DIPERLUAS: saat PAY (pembayaran), APR (keputusan), dan konversi
| kandidat -> employee ada, pasang trait pada Action nyata dan uji efek uangnya.
| Uji kebersamaan (dua proses bersamaan) memerlukan MySQL, bukan SQLite memori.
*/

it('runs the effect once when called twice with the same key', function () {
    $effects = 0;
    $action = new FakeIdempotentAction;

    $first = $action->handle('pay-001', function () use (&$effects) {
        $effects++;
    });
    $second = $action->handle('pay-001', function () use (&$effects) {
        $effects++;
    });

    expect($effects)->toBe(1)->and($first)->toBeTrue()->and($second)->toBeFalse();
});

it('runs the effect for different keys', function () {
    $effects = 0;
    $action = new FakeIdempotentAction;

    foreach (['pay-001', 'pay-002'] as $key) {
        $action->handle($key, function () use (&$effects) {
            $effects++;
        });
    }

    expect($effects)->toBe(2);
});

it('scopes keys per action class', function () {
    $effects = 0;
    $count = function () use (&$effects) {
        $effects++;
    };

    (new FakeIdempotentAction)->handle('same-key', $count);
    (new FakeOtherIdempotentAction)->handle('same-key', $count);

    expect($effects)->toBe(2);
});

it('does not consume the key when the effect fails, so a retry can succeed', function () {
    $action = new FakeIdempotentAction;

    expect(fn () => $action->handle('pay-009', fn () => throw new RuntimeException('gagal')))->toThrow(RuntimeException::class);

    $effects = 0;
    $retried = $action->handle('pay-009', function () use (&$effects) {
        $effects++;
    });

    expect($retried)->toBeTrue()->and($effects)->toBe(1);
});

it('requires the critical Actions of finished modules to use the Idempotent trait', function () {
    // PERLU DIPERLUAS: tambahkan Action yang mengubah status final atau uang saat modulnya dibangun (PAY, ...).
    $critical = [
        AssignRole::class, ApproveAssignment::class,
        RejectAssignment::class, RevokeAssignment::class,
        ReviewRoleVersion::class, ActivateRoleVersion::class,
        RevokeRole::class,
        DeactivateUser::class, ActivateUser::class,
        CreateUser::class, ResetUserPassword::class,
        ApprovalEngine::class, SaveWorkflowDraft::class, ActivateWorkflow::class, CreateDelegation::class, RevokeDelegation::class, // APR
        SaveParameterDraft::class, ValidateParameter::class, ReturnParameter::class, PublishParameter::class, RollbackParameter::class, ApplyParameterImport::class, // CFG
        UploadDocument::class, UploadNewVersion::class, ArchiveDocument::class, FinalizeDocument::class, // DOC
        SaveUnitChange::class, SavePositionChange::class, SaveSupervisorChange::class, SubmitOrgChange::class, // ORG
        CreateEmployee::class, UpdateEmployeeProfile::class, ChangeEmployment::class, ValidateEmployee::class, ActivateEmployee::class, DeactivateEmployee::class, // EMP
        LinkEmployeeAccount::class, SubmitSensitiveChange::class, ApplyEmployeeImport::class, // EMP
        SaveClient::class, SaveClientContact::class, ActivateClient::class, DeactivateClient::class, RequestClosureOverride::class, // CLI
        SaveProject::class, SubmitProject::class, SaveQuota::class, SubmitQuota::class, LinkProjectSite::class, UnlinkProjectSite::class, StartClosing::class, CloseProject::class, // PRO
        SaveRegion::class, SaveSite::class, PublishGeofence::class, ActivateSite::class, DeactivateSite::class, // SITE
        PlaceEmployee::class, MutateAssignment::class, ChangeAssignmentEnd::class, CancelAssignment::class, // ASN
        SaveManpowerRequest::class, SubmitManpowerRequest::class, CancelManpowerRequest::class, CloseManpowerRequest::class, LinkFill::class, UnlinkFill::class, CreateReplacement::class, // MAN
        SaveShiftTemplate::class, DeactivateShiftTemplate::class, SaveShiftEntry::class, DiscardShiftDraft::class, PublishShifts::class, SubmitShiftCorrection::class, // SHF
        ApplyShiftBulk::class, SaveShiftPattern::class, DeactivateShiftPattern::class, SaveCalendarException::class, DeactivateCalendarException::class, ApplyShiftImport::class, // SHF
        ApplyAttendanceImport::class, ClockAttendance::class, ReviewAttendance::class, SaveAttendancePolicy::class, SubmitAttendanceCorrection::class, // ATT
        AdjustLeaveBalance::class, CancelLeaveRequest::class, DeactivateLeaveType::class, GrantLeaveBalance::class, SaveLeaveType::class, SubmitLeaveRequest::class, // LEV
        CancelOvertime::class, ExportOvertime::class, RealizeOvertime::class, SubmitOvertime::class, VerifyOvertime::class, // OVT
        AssignFormTemplate::class, CreateFormTemplate::class, DiscardFormDraft::class, EndFormAssignment::class, MoveFormField::class, PublishFormVersion::class, RemoveFormField::class, RetireFormTemplate::class, SaveFormDraft::class, SaveFormField::class, StartFormDraft::class, // FRM
        AddWorkPhotos::class, RemoveWorkPhotos::class, SaveWorkReport::class, SubmitWorkReport::class, // WRK
        ActivateKpiVersion::class, AssignKpi::class, CalculateKpi::class, CancelKpiAssessment::class, ChangeKpiTarget::class, CreateKpiTemplate::class, DiscardKpiDraft::class, RemoveKpiIndicator::class, ReopenKpi::class, RetireKpiTemplate::class, SaveKpiDraft::class, SaveKpiIndicator::class, SaveKpiInput::class, StartKpiDraft::class, SubmitKpi::class, // KPI
        CreateReviews::class, PublishReview::class, ReviseReview::class, SaveAssessment::class, SubmitReview::class, // PER
        CreateInvoice::class, EditInvoice::class, ProgressInvoice::class, SaveRate::class, // Billing
        RespondFeedback::class, SubmitFeedback::class, // ClientPortal
        AssignParticipants::class, IssueCertificate::class, RecordCompletion::class, SaveCourse::class, ScheduleSession::class, // Training
        ProgressOffboarding::class, SubmitOffboarding::class, // Offboarding
        AdjustStock::class, HandOverAsset::class, ProgressAsset::class, ReturnAsset::class, SaveAsset::class, // Asset
        CancelClaim::class, ProgressClaim::class, SaveClaimCategory::class, SubmitClaim::class, // Reimbursement
        RequestReportExport::class, // rpt
        AssignTicket::class, CreateTicket::class, ProgressTicket::class, ReplyTicket::class, SaveTicketCategory::class, // hlp
        CreatePayrollPeriod::class, ProgressPayroll::class, RecordPayment::class, SavePayAdjustment::class, SaveSalaryStructure::class, // payroll
        ActivateTaxRule::class, EnterTaxAmount::class, ReviewTaxPeriod::class, SaveTaxProfile::class, SaveTaxRule::class, // tax
        SaveBenefitProgram::class, SaveEnrollment::class, // benefit
        CreateOnboarding::class, ProgressOnboarding::class, SaveRequirements::class, UpdateOnboardingItem::class, // onboarding
        GenerateContracts::class, ProgressContract::class, SaveContractTemplate::class, SubmitContract::class, SubmitContractTemplate::class, // contract
        AssignAssessment::class, DecideAssessment::class, ReopenAssessment::class, RetireAssessmentTemplate::class, SaveCandidateAssessment::class, SaveAssessmentTemplate::class, // assessment
        HireCandidate::class, MoveCandidate::class, RecordInterview::class, RejectCandidate::class, ReopenCandidate::class, RespondOffer::class, SaveOffer::class, SaveStages::class, ScheduleInterview::class, SubmitOffer::class, // None
        CloseVacancy::class, SaveVacancy::class, SubmitVacancy::class, SaveProfile::class, SubmitApplication::class, WithdrawApplication::class, // ATS, CAR
    ];

    $without = array_values(array_filter($critical, fn ($class) => ! in_array(Idempotent::class, class_uses_recursive($class), true)));

    expect($without)->toBe([]);
});
