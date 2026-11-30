<?php

namespace Database\Seeders\Demo;

use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Billing\Actions\ProgressInvoice;
use App\Modules\Kpi\Actions\CalculateKpi;
use App\Modules\Kpi\Actions\ReviewKpi;
use App\Modules\Kpi\Actions\SaveKpiInput;
use App\Modules\Kpi\Actions\SubmitKpi;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\ProgressPayroll;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Performance\Actions\CreateReviews;
use App\Modules\Performance\Actions\DecideReview;
use App\Modules\Performance\Actions\PublishReview;
use App\Modules\Performance\Actions\SaveAssessment;
use App\Modules\Performance\Actions\SubmitReview;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Modules\Tax\Models\TaxResult;

/** Penutupan bulan lalu: KPI, penilaian kinerja, payroll sampai slip terbit, dan tagihan klien. */
final class DemoMonthClose
{
    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $this->demo->at($this->demo->monthStart()->addDay()->toDateString(), '09:00');
        $this->performance();
        $this->payroll();
        $this->invoice();
        $this->demo->now();
    }

    private function performance(): void
    {
        $period = $this->demo->historyStart->format('Y-m');

        foreach (array_values($this->demo->employees) as $i => $employee) {
            $assessment = KpiAssessment::query()->where('employee_id', $employee->id)->where('period', $period)->sole();

            foreach (KpiIndicator::query()->where('version_id', $assessment->template_version_id)->orderBy('position')->get() as $n => $indicator) {
                app(SaveKpiInput::class)->handle($this->demo->maker, $assessment->fresh(), $indicator, ['kind' => 'actual', 'value' => (string) (72 + ($i * 5 + $n * 7) % 28), 'note' => 'Angka contoh (demo)'], $this->demo->key());
            }

            app(CalculateKpi::class)->handle($this->demo->maker, $assessment->fresh(), $this->demo->key());
            app(SubmitKpi::class)->handle($this->demo->maker, $assessment->fresh(), $this->demo->key());
            app(ReviewKpi::class)->handle($this->demo->checker, $assessment->fresh(), 'approve', null, $this->demo->key());

            $review = app(CreateReviews::class)->handle($this->demo->maker, ['assessment_ids' => [$assessment->id]], $this->demo->key());
            app(SubmitReview::class)->handle($this->demo->maker, $review->fresh(), $this->demo->key());
            app(SaveAssessment::class)->handle($this->demo->checker, $review->fresh(), ['manual_score' => (string) (78 + $i * 2), 'manual_reason' => 'Disiplin dan pelayanan (demo)',
                'feedback' => 'Pertahankan pelayanan', 'improvement_plan' => 'Latihan komunikasi', 'private_note' => null], true, $this->demo->key());

            // Penilaian karyawan2 dibiarkan menunggu keputusan.
            if ($employee->id !== $this->demo->employees['karyawan2']->id) {
                app(DecideReview::class)->handle($this->demo->payer, $review->fresh(), 'approve', null, $this->demo->key());
                app(PublishReview::class)->handle($this->demo->payer, $review->fresh(), $this->demo->key());
            }
        }
    }

    private function payroll(): void
    {
        $month = $this->demo->historyStart->format('Y-m');

        if (PayrollPeriod::query()->where('code', $month)->exists()) {
            $this->demo->console?->warn("Periode payroll {$month} sudah ada; payroll demo dilewati.");

            return;
        }

        $period = app(CreatePayrollPeriod::class)->handle($this->demo->maker, ['month' => $month], $this->demo->key());
        $step = fn (string $name, $actor) => app(ProgressPayroll::class)->handle($actor, $period->fresh(), $name, null, $this->demo->key());

        // Upah lembur belum diputuskan (DEC-04): lembur terverifikasi diisi sebagai komponen koreksi contoh.
        $overtime = OvertimeRequest::query()->whereIn('employee_id', array_map(fn ($e) => $e->id, array_values($this->demo->employees)))->where('status', 'approved')
            ->whereDate('work_date', '>=', $period->period_start->toDateString())->whereDate('work_date', '<=', $period->period_end->toDateString())->with('employee')->get()->unique('employee_id');

        foreach ($overtime as $request) {
            app(SavePayAdjustment::class)->handle($this->demo->maker, $period->fresh(), ['employee_number' => $request->employee->employee_number, 'code' => 'OVERTIME', 'name' => 'Lembur (nilai contoh)',
                'kind' => 'earning', 'amount' => '75000', 'taxable' => true, 'reason' => 'Contoh data demo'], $this->demo->key());
        }

        $step('cutoff', $this->demo->maker);
        $step('calculate', $this->demo->maker);

        if (TaxResult::query()->where('period_id', $period->id)->where('status', 'calculated')->exists()) {
            app(ReviewTaxPeriod::class)->handle($this->demo->checker, $period->id, $this->demo->key());
        }

        $step('review', $this->demo->checker);
        $step('submit', $this->demo->maker);
        $this->demo->approve($period->fresh());
        $step('prepare', $this->demo->payer);
        app(RecordPayment::class)->handle($this->demo->payer, $period->fresh(), Payment::query()->where('period_id', $period->id)->pluck('id')->all(), 'DEMO-TRF-'.$month, $this->demo->key());
        $step('reconcile', $this->demo->payer);
        $step('publish', $this->demo->checker);
    }

    private function invoice(): void
    {
        $key = fn () => $this->demo->key();
        $invoice = app(CreateInvoice::class)->handle($this->demo->maker, ['project_id' => $this->demo->project->id, 'month' => $this->demo->historyStart->format('Y-m')], $key());
        $invoice = app(EditInvoice::class)->handle($this->demo->maker, $invoice, 'calculate', [], $key());
        app(ProgressInvoice::class)->handle($this->demo->checker, $invoice->fresh(), 'review', [], $key());
        app(ProgressInvoice::class)->handle($this->demo->maker, $invoice->fresh(), 'submit', [], $key());
        $this->demo->approve($invoice->fresh(), $this->demo->payer);
        app(ProgressInvoice::class)->handle($this->demo->maker, $invoice->fresh(), 'issue', [], $key());
    }
}
