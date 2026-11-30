<?php

namespace Database\Seeders;

use App\Modules\Assessment\Database\Seeders\AssessmentSeeder;
use App\Modules\Attendance\Database\Seeders\AttendanceSeeder;
use App\Modules\Audit\Database\Seeders\AuditSeeder;
use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Client\Database\Seeders\ClientSeeder;
use App\Modules\Contract\Database\Seeders\ContractSeeder;
use App\Modules\Employee\Database\Seeders\EmployeeSeeder;
use App\Modules\Helpdesk\Database\Seeders\HelpdeskSeeder;
use App\Modules\Kpi\Database\Seeders\KpiSeeder;
use App\Modules\Leave\Database\Seeders\LeaveSeeder;
use App\Modules\Manpower\Database\Seeders\ManpowerSeeder;
use App\Modules\Offboarding\Database\Seeders\OffboardingSeeder;
use App\Modules\Onboarding\Database\Seeders\OnboardingSeeder;
use App\Modules\Organization\Database\Seeders\OrgSeeder;
use App\Modules\Overtime\Database\Seeders\OvertimeSeeder;
use App\Modules\Payroll\Database\Seeders\PayrollSeeder;
use App\Modules\Performance\Database\Seeders\PerformanceSeeder;
use App\Modules\Project\Database\Seeders\ProjectSeeder;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Recruitment\Database\Seeders\RecruitmentSeeder;
use App\Modules\Reimbursement\Database\Seeders\ReimbursementSeeder;
use App\Modules\Shift\Database\Seeders\ShiftSeeder;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // TODO-DEC-08: role awal dari PRD bagian L, semua berstatus Draft.
        $this->call(RbacSeeder::class);
        $this->call(NotificationSeeder::class);
        $this->call(AuditSeeder::class);
        $this->call(OrgSeeder::class);
        $this->call(EmployeeSeeder::class);
        $this->call(ClientSeeder::class);
        $this->call(ProjectSeeder::class);
        $this->call(ManpowerSeeder::class);
        $this->call(ShiftSeeder::class);
        $this->call(AttendanceSeeder::class);
        $this->call(LeaveSeeder::class);
        $this->call(OvertimeSeeder::class);
        $this->call(WorkSeeder::class);
        $this->call(KpiSeeder::class);
        $this->call(PerformanceSeeder::class);
        $this->call(RecruitmentSeeder::class);
        $this->call(BillingSeeder::class);
        $this->call(OffboardingSeeder::class);
        $this->call(ReimbursementSeeder::class);
        $this->call(HelpdeskSeeder::class);
        $this->call(PayrollSeeder::class);
        $this->call(OnboardingSeeder::class);
        $this->call(ContractSeeder::class);
        $this->call(AssessmentSeeder::class);
        $this->call(AdminUserSeeder::class);
    }
}
