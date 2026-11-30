<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\ProgressPayroll;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Database\Seeders\PayrollSeeder;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Tax\Actions\ActivateTaxRule;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Modules\Tax\Actions\SaveTaxProfile;
use App\Modules\Tax\Actions\SaveTaxRule;
use App\Modules\Tax\Models\TaxResult;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Carbon;

/**
 * Pembantu test BEN, TAX, PAY. Angka contoh H.2 PRD, BUKAN tarif resmi (DEC-04). Waktu 2026-12-01 (periode contoh 2026-11);
 * karyawan dibuat sebelumnya.
 */
final class PayrollFixtures
{
    public const PERIOD = '2026-11';

    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new PayrollSeeder)->run();
    }

    /** @param list<string> $permissions  @param array<string, string> $fields */
    public static function actor(array $permissions, array $fields = [], array $scopes = [['company']]): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('pay-'.$user->id, ['PORTAL.management', ...$permissions], $fields), $scopes);

        return $user->fresh(); // memuat nilai bawaan kolom (session_epoch) seperti pengguna sungguhan
    }

    public static function staff(): User
    {
        return self::actor(['PAY.view', 'PAY.calculate', 'PAY.adjust', 'PAY.submit'], ['employee.salary' => 'edit', 'employee.bank_account' => 'view']);
    }

    public static function manager(): User
    {
        return self::actor(['PAY.view', 'PAY.review', 'PAY.approve', 'PAY.publish'], ['employee.salary' => 'view']);
    }

    public static function finance(): User
    {
        return self::actor(['PAY.view', 'PAY.payment', 'PAY.reconcile'], ['employee.bank_account' => 'view']);
    }

    public static function tax(): User
    {
        return self::actor(['TAX.view', 'TAX.calculate', 'TAX.review', 'TAX.export', 'PAY.view'], ['payroll.tax_components' => 'edit']);
    }

    public static function employee(): Employee
    {
        $worker = AttendanceFixtures::worker();
        Rbac::grant($worker['user'], Rbac::role('pay-emp-'.$worker['user']->id, ['PAY.view', 'PAY.download', 'TAX.view', 'BEN.view']), [['own']]);

        return $worker['employee'];
    }

    public static function salary(Employee $employee, string $lines, string $from = '2026-11-01', ?User $actor = null): mixed
    {
        return app(SaveSalaryStructure::class)->handle($actor ?? self::staff(), ['employee_number' => $employee->employee_number, 'effective_from' => $from, 'components' => $lines, 'reason' => 'Contoh'], 'sl-'.uniqid());
    }

    /** Aturan pajak contoh 0% dan profil tiap karyawan. @param list<Employee> $employees */
    public static function taxReady(array $employees, float $percent = 0): void
    {
        $maker = self::tax();
        $rule = app(SaveTaxRule::class)->handle($maker, ['method' => 'flat_percent', 'percent' => (string) $percent, 'note' => 'Contoh uji, bukan tarif resmi', 'effective_from' => '2026-01-01'], 'tr-'.uniqid());
        app(ActivateTaxRule::class)->handle(self::tax(), $rule, 'ta-'.uniqid());

        foreach ($employees as $e) {
            app(SaveTaxProfile::class)->handle($maker, ['employee_number' => $e->employee_number, 'tax_status' => 'CONTOH', 'tax_number' => '123456789012345', 'effective_from' => '2026-01-01'], 'tp-'.uniqid());
        }
    }

    public static function period(string $month = self::PERIOD): PayrollPeriod
    {
        return app(CreatePayrollPeriod::class)->handle(self::staff(), ['month' => $month], 'pp-'.uniqid());
    }

    public static function step(PayrollPeriod $period, string $step, ?User $actor = null, ?string $reason = null): ?PayrollPeriod
    {
        $actor ??= match ($step) {
            'review', 'publish' => self::manager(), 'prepare', 'reconcile', 'close' => self::finance(), default => self::staff()
        };

        return app(ProgressPayroll::class)->handle($actor, $period->fresh(), $step, $reason, 'ps-'.uniqid());
    }

    public static function adjust(PayrollPeriod $period, Employee $e, string $code, string $kind, int $amount): void
    {
        app(SavePayAdjustment::class)->handle(self::staff(), $period->fresh(), ['employee_number' => $e->employee_number, 'code' => $code, 'name' => ucfirst(strtolower($code)), 'kind' => $kind, 'amount' => (string) $amount, 'taxable' => $kind === 'earning', 'reason' => 'Contoh'], 'aj-'.uniqid());
    }

    public static function decide(PayrollPeriod $period, ?User $actor = null, string $decision = 'approve'): void
    {
        $approval = ApprovalRequest::where('transaction_type', 'pay.run')->where('subject_id', $period->id)->where('status', 'in_review')->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::manager(), $decision, $decision === 'approve' ? null : 'Periksa', 'pd-'.uniqid());
    }

    public static function approve(PayrollPeriod $period): PayrollPeriod
    {
        self::step($period, 'cutoff');
        self::step($period, 'calculate');

        if (TaxResult::where('period_id', $period->id)->where('status', 'calculated')->exists()) {
            app(ReviewTaxPeriod::class)->handle(self::tax(), $period->id, 'rv-'.uniqid());
        }

        self::step($period, 'review');
        self::step($period, 'submit');
        self::decide($period);

        return $period->fresh();
    }

    public static function closeMonth(): void
    {
        Carbon::setTestNow('2026-12-01 01:00:00');
    }
}
