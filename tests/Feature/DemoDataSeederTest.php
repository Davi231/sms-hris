<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Asset\Models\Handover;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Benefit\Models\Enrollment;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Career\Models\Application;
use App\Modules\ClientPortal\Models\Feedback;
use App\Modules\Contract\Models\Contract;
use App\Modules\Document\Models\Document;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Training\Models\Certificate;
use App\Modules\Work\Models\WorkReport;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/* Data dummy semua menu untuk uji coba di dev, dengan fokus absensi karyawan. */

beforeEach(function () {
    foreach (array_keys(config('filesystems.disks')) as $disk) {
        Storage::fake($disk);
    }
});

afterEach(fn () => Carbon::setTestNow());

/** Tiap menu punya isi. */
function demoModels(): array
{
    return [
        Employee::class, ShiftEntry::class, AttendanceRecord::class, LeaveRequest::class, OvertimeRequest::class, FormTemplate::class, WorkReport::class,
        KpiAssessment::class, PerformanceReview::class, ManpowerRequest::class, Vacancy::class, Application::class, Offer::class, Assessment::class, Contract::class, OnboardingCase::class,
        PayrollPeriod::class, PayResult::class, TaxResult::class, Enrollment::class, ReimbursementClaim::class, Ticket::class, Handover::class, Certificate::class,
        OffboardingCase::class, Invoice::class, Feedback::class, Document::class, ApprovalRequest::class,
    ];
}

it('fills every menu, leaves things to try, and lets the employee clock in today', function (string $now) {
    Carbon::setTestNow($now);
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);

    foreach (demoModels() as $model) {
        expect($model::query()->count())->toBeGreaterThan(0, class_basename($model).' kosong');
    }

    $pending = ApprovalRequest::query()->where('status', 'in_review')->pluck('transaction_type')->unique();
    expect($pending)->toContain('lev.request', 'ovt.request', 'att.correction', 'ats.offer', 'ctr.contract')
        ->and(PayrollPeriod::query()->whereNotNull('published_at')->exists())->toBeTrue()
        // Akun pembantu seeder tidak tertinggal aktif.
        ->and(User::query()->where('username', 'like', 'demo.%')->get()->every(fn (User $u) => ! $u->isActive()))->toBeTrue()
        ->and(RoleAssignment::query()->whereIn('user_id', User::query()->where('username', 'like', 'demo.%')->select('id'))->where('status', 'active')->exists())->toBeFalse();

    $user = User::query()->where('username', 'karyawan')->sole();
    $employee = Employee::query()->where('user_id', $user->id)->sole();
    $today = now('Asia/Jakarta')->toDateString();
    expect(AttendanceRecord::query()->where('employee_id', $employee->id)->count())->toBeGreaterThan(10)
        ->and(AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $today)->exists())->toBeFalse();

    $this->post('/login', ['identity' => 'karyawan', 'password' => '123'])->assertRedirect();
    $this->get(route('att.mine'))->assertOk()->assertSee(__('att::att.ui.clock_in'));
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'demo-in', 'latitude' => '-6.1753924', 'longitude' => '106.8271528', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    $record = AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $today)->sole();
    expect($record->needs_review)->toBeFalse();
    $this->post(route('att.clock'), ['type' => 'out', 'key' => 'demo-out', 'latitude' => '-6.1753924', 'longitude' => '106.8271528', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');

    // Libur (karyawan5) dan cuti disetujui (karyawan6): clock in ditolak.
    foreach (['karyawan5', 'karyawan6'] as $name) {
        $this->flushSession();
        $this->actingAs(User::query()->where('username', $name)->sole())->from(route('att.mine'))
            ->post(route('att.clock'), ['type' => 'in', 'key' => 'demo-no-'.$name, 'latitude' => '-6.1753924', 'longitude' => '106.8271528'])->assertSessionHasErrors('type');
    }
})->with(['akhir bulan' => '2026-11-30 03:00:00', 'awal bulan, dini hari' => '2026-12-31 17:30:00', 'tengah bulan' => '2027-03-17 16:00:00']);

it('renders every page without a server error for the main roles', function () {
    Carbon::setTestNow('2026-11-18 03:00:00');
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);

    $pages = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{') && ! str_starts_with($r->uri(), '_') && ! str_starts_with($r->uri(), 'livewire') && $r->uri() !== 'up')
        ->map(fn ($r) => '/'.ltrim($r->uri(), '/'))->unique()->values();
    $failures = [];

    foreach (['superadmin', 'hr', 'hrmanager', 'rekrutmen', 'payroll', 'payrollmanager', 'pajak', 'finance', 'benefit', 'operasional', 'supervisor', 'absensi', 'kinerja', 'helpdesk', 'ga', 'karyawan', 'karyawan2', 'karyawan6', 'pelamar', 'klien'] as $name) {
        $user = User::query()->where('username', $name)->sole();

        foreach ($pages as $page) {
            $status = $this->actingAs($user)->get($page)->getStatusCode();

            if ($status >= 500) {
                $failures[] = "{$name} {$page} {$status}";
            }
        }
    }

    expect($pages->count())->toBeGreaterThan(60)->and($failures)->toBe([]);
});

it('only tops up the schedule when run again', function () {
    Carbon::setTestNow('2026-11-18 03:00:00');
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);
    $counts = collect(demoModels())->reject(fn ($m) => in_array($m, [ShiftEntry::class], true))->mapWithKeys(fn ($m) => [$m => $m::query()->count()]);
    $users = User::query()->count();
    $shifts = ShiftEntry::query()->count();

    Carbon::setTestNow('2026-12-10 03:00:00');
    $this->seed(DemoDataSeeder::class);

    expect(User::query()->count())->toBe($users)->and(ShiftEntry::query()->count())->toBeGreaterThan($shifts);

    foreach ($counts as $model => $count) {
        expect($model::query()->count())->toBe($count, class_basename($model).' bertambah');
    }

    $employee = Employee::query()->where('user_id', User::query()->where('username', 'karyawan')->value('id'))->sole();
    expect(ShiftEntry::query()->where('employee_id', $employee->id)->where('state', 'published')->whereDate('work_date', '2027-01-09')->exists())->toBeTrue();
    $this->post('/login', ['identity' => 'karyawan', 'password' => '123']);
    $this->post(route('att.clock'), ['type' => 'in', 'key' => 'demo-in-2', 'latitude' => '-6.1753924', 'longitude' => '106.8271528', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
});

it('moves the demo site to the given point so clock in counts as inside the radius', function () {
    Carbon::setTestNow('2026-11-18 03:00:00');
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);

    putenv('DEMO_LAT=-7.2574719');
    putenv('DEMO_LNG=112.7520883');

    try {
        $this->seed(DemoDataSeeder::class);
    } finally {
        putenv('DEMO_LAT');
        putenv('DEMO_LNG');
    }

    $user = User::query()->where('username', 'karyawan')->sole();
    $this->actingAs($user)->post(route('att.clock'), ['type' => 'in', 'key' => 'demo-moved', 'latitude' => '-7.2574719', 'longitude' => '112.7520883', 'accuracy' => 10])->assertSessionHas('feedback.type', 'success');
    $record = AttendanceRecord::query()->where('employee_id', Employee::query()->where('user_id', $user->id)->value('id'))->whereDate('work_date', '2026-11-18')->sole();

    expect($record->needs_review)->toBeFalse()->and($record->exceptions)->toBe([]);
});

it('refuses to run outside local and testing', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $before = User::query()->count();

    expect(fn () => app(DemoDataSeeder::class)->run())->toThrow(RuntimeException::class)->and(User::query()->count())->toBe($before);
});

it('is not part of the default database seeder', function () {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))->not->toContain('DemoDataSeeder');
});
