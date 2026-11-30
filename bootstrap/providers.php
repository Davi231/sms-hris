<?php

use App\Modules\Approval\ApprovalServiceProvider;
use App\Modules\Assessment\AssessmentServiceProvider;
use App\Modules\Asset\AssetServiceProvider;
use App\Modules\Assignment\AssignmentServiceProvider;
use App\Modules\Attendance\AttendanceServiceProvider;
use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Auth\AuthServiceProvider;
use App\Modules\Benefit\BenefitServiceProvider;
use App\Modules\Billing\BillingServiceProvider;
use App\Modules\Career\CareerServiceProvider;
use App\Modules\Client\ClientServiceProvider;
use App\Modules\ClientPortal\ClientPortalServiceProvider;
use App\Modules\Config\ConfigServiceProvider;
use App\Modules\Contract\ContractServiceProvider;
use App\Modules\Dashboard\DashboardServiceProvider;
use App\Modules\Document\DocumentServiceProvider;
use App\Modules\Employee\EmployeeServiceProvider;
use App\Modules\Ess\EssServiceProvider;
use App\Modules\Form\FormServiceProvider;
use App\Modules\Guide\GuideServiceProvider;
use App\Modules\Helpdesk\HelpdeskServiceProvider;
use App\Modules\Kpi\KpiServiceProvider;
use App\Modules\Leave\LeaveServiceProvider;
use App\Modules\Manpower\ManpowerServiceProvider;
use App\Modules\Notification\NotificationServiceProvider;
use App\Modules\Offboarding\OffboardingServiceProvider;
use App\Modules\Onboarding\OnboardingServiceProvider;
use App\Modules\Organization\OrganizationServiceProvider;
use App\Modules\Overtime\OvertimeServiceProvider;
use App\Modules\Payroll\PayrollServiceProvider;
use App\Modules\Performance\PerformanceServiceProvider;
use App\Modules\Project\ProjectServiceProvider;
use App\Modules\Rbac\RbacServiceProvider;
use App\Modules\Recruitment\RecruitmentServiceProvider;
use App\Modules\Reimbursement\ReimbursementServiceProvider;
use App\Modules\Report\ReportServiceProvider;
use App\Modules\Shift\ShiftServiceProvider;
use App\Modules\Site\SiteServiceProvider;
use App\Modules\Tax\TaxServiceProvider;
use App\Modules\Training\TrainingServiceProvider;
use App\Modules\Work\WorkServiceProvider;
use App\Providers\AppServiceProvider;
use App\Support\Scope\AccessServiceProvider;

return [
    AppServiceProvider::class,
    AccessServiceProvider::class,
    ConfigServiceProvider::class,
    AuditServiceProvider::class,
    ApprovalServiceProvider::class,
    DocumentServiceProvider::class,
    OrganizationServiceProvider::class,
    EmployeeServiceProvider::class,
    ClientServiceProvider::class,
    ProjectServiceProvider::class,
    SiteServiceProvider::class,
    AssignmentServiceProvider::class,
    ManpowerServiceProvider::class,
    ShiftServiceProvider::class,
    AttendanceServiceProvider::class,
    LeaveServiceProvider::class,
    OvertimeServiceProvider::class,
    FormServiceProvider::class,
    WorkServiceProvider::class,
    KpiServiceProvider::class,
    PerformanceServiceProvider::class,
    RecruitmentServiceProvider::class,
    CareerServiceProvider::class,
    HelpdeskServiceProvider::class,
    GuideServiceProvider::class,
    DashboardServiceProvider::class,
    ReportServiceProvider::class,
    EssServiceProvider::class,
    PayrollServiceProvider::class,
    TaxServiceProvider::class,
    BenefitServiceProvider::class,
    OnboardingServiceProvider::class,
    ContractServiceProvider::class,
    AssessmentServiceProvider::class,
    AuthServiceProvider::class,
    NotificationServiceProvider::class,
    RbacServiceProvider::class,
    ReimbursementServiceProvider::class,
    AssetServiceProvider::class,
    OffboardingServiceProvider::class,
    TrainingServiceProvider::class,
    ClientPortalServiceProvider::class,
    BillingServiceProvider::class,
];
