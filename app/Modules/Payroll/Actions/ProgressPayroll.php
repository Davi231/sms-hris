<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Notification\Notifier;
use App\Modules\Offboarding\OffboardingReader;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayInput;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayrollArchive;
use App\Modules\Payroll\PayrollCalculator;
use App\Modules\Payroll\PayrollSnapshot;
use App\Modules\Payroll\PayRules;
use App\Modules\Tax\TaxEngine;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** WF-PAY: cut-off, hitung, review, ajukan, buka kembali, publikasi, siapkan pembayaran, rekonsiliasi, tutup. Kalkulasi, persetujuan, dan pembayaran memakai izin terpisah. */
class ProgressPayroll
{
    use Idempotent;

    public function __construct(private readonly PayrollSnapshot $snapshot, private readonly PayrollCalculator $calculator, private readonly TaxEngine $tax, private readonly ApprovalEngine $engine, private readonly Notifier $notifier, private readonly AuditLogger $audit,
        private readonly PayRules $rules, private readonly PayrollArchive $archive, private readonly OffboardingReader $exits) {}

    /** langkah => [izin, status asal] */
    public const STEPS = [
        'cutoff' => ['PAY.calculate', ['open']], 'calculate' => ['PAY.calculate', ['cutoff', 'calculated', 'reviewed']], 'review' => ['PAY.review', ['calculated']], 'submit' => ['PAY.submit', ['reviewed']],
        'reopen' => ['PAY.adjust', ['cutoff', 'calculated', 'reviewed', 'approved', 'payment_pending']], 'publish' => ['PAY.publish', ['approved', 'payment_pending', 'paid', 'reconciled', 'closed']],
        'prepare' => ['PAY.payment', ['approved']], 'void_export' => ['PAY.payment', ['payment_pending']], 'reconcile' => ['PAY.reconcile', ['paid']], 'close' => ['PAY.reconcile', ['reconciled']],
    ];

    public function handle(User $actor, PayrollPeriod $period, string $step, ?string $reason, string $idempotencyKey): ?PayrollPeriod
    {
        [$permission, $from] = self::STEPS[$step] ?? abort(404);
        Gate::forUser($actor)->authorize($permission, new SimulatedResource($period->scopeAttributes()));

        $result = null;

        $this->once('pay.step.'.$idempotencyKey, function () use ($actor, $period, $step, $from, $reason, $idempotencyKey, &$result) {
            $locked = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);

            if (! in_array($locked->getAttribute('status'), $from, true)) {
                PayRules::fail('period', 'status');
            }

            if (in_array($step, ['prepare', 'void_export'], true) && ! $this->rules->mayHandlePayment($actor, $locked)) {
                PayRules::fail('period', 'payer');
            }

            match ($step) {
                'cutoff' => $this->cutoff($actor, $locked),
                'calculate' => $this->calculate($actor, $locked),
                'review' => $this->review($actor, $locked),
                'submit' => $this->submit($actor, $locked, $idempotencyKey),
                'reopen' => $this->reopen($actor, $locked, trim((string) $reason)),
                'publish' => $this->publish($locked),
                'prepare' => $this->prepare($locked),
                'void_export' => $this->voidExport($actor, $locked, trim((string) $reason)),
                'reconcile' => $locked->update(['status' => 'reconciled']),
                'close' => $locked->update(['status' => 'closed', 'locked_at' => now()]),
            };
            $this->audit->record('payroll.period.'.$step, actor: $actor, object: $locked, critical: true, version: $locked->revision, metadata: ['reason' => $reason]);
            $result = $locked->fresh();
        });

        return $result;
    }

    private function cutoff(User $actor, PayrollPeriod $period): void
    {
        PayInput::query()->where('period_id', $period->id)->delete(); // snapshot lama sebelum disetujui boleh diganti

        if ($period->type === 'regular') {
            $this->regularInputs($period);
        } else {
            // Periode koreksi: hanya karyawan yang punya komponen koreksi.
            foreach (PayAdjustment::query()->where('period_id', $period->id)->whereNull('removed_at')->distinct()->pluck('employee_id') as $id) {
                PayInput::create(['period_id' => $period->id, 'employee_id' => $id, 'data' => []]);
            }
        }

        // Daftar yang isinya hanya karyawan tanpa struktur gaji sama dengan kosong.
        if (PayInput::query()->where('period_id', $period->id)->get()->every(fn (PayInput $i) => $i->data['missing_salary'] ?? false)) {
            PayRules::fail('period', 'empty');
        }

        $period->update(['status' => 'cutoff', 'cutoff_at' => now(), 'last_edited_by' => $actor->getKey()]);
    }

    /**
     * Karyawan aktif, ditambah yang keluar pada atau sesudah awal periode. Hari kerja terakhir dari offboarding mengalahkan tanggal
     * penonaktifan (pencabutan akses bisa terlambat). Yang belum punya struktur gaji tetap tercantum sebagai diblokir (EX-PAY).
     */
    private function regularInputs(PayrollPeriod $period): void
    {
        [$from, $to] = [$period->period_start->toDateString(), $period->period_end->toDateString()];
        $start = Carbon::createFromFormat('!Y-m-d', $from, BusinessDate::zone())->utc();
        $employees = Employee::query()->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($w) => $w->where('status', 'inactive')->where('deactivated_at', '>=', $start)))->orderBy('id')->get();
        $exits = $this->exits->latest($employees->pluck('id')->all());

        foreach ($employees as $employee) {
            $exit = $exits->get($employee->id);
            // Proses keluar lama milik karyawan yang sudah aktif lagi diabaikan.
            $applies = $exit !== null && ($employee->status === 'inactive' || ! $exit['revoked']);
            $leftOn = $applies ? $exit['last_day'] : ($employee->status === 'inactive' ? $employee->deactivated_at->timezone(BusinessDate::zone())->toDateString() : null);

            if (($leftOn !== null && $leftOn < $from) || ($employee->join_date !== null && substr((string) $employee->join_date, 0, 10) > $to)) {
                continue;
            }

            PayInput::create(['period_id' => $period->id, 'employee_id' => $employee->id, 'data' => $this->snapshot->build($period, $employee, $leftOn !== null && $leftOn <= $to ? $leftOn : null)]);
        }
    }

    private function calculate(User $actor, PayrollPeriod $period): void
    {
        $this->archive->keep($period, 'recalculate', (int) $actor->getKey());
        $adjustments = PayAdjustment::query()->where('period_id', $period->id)->whereNull('removed_at')->orderBy('id')->get()->groupBy('employee_id');
        $inputs = PayInput::query()->where('period_id', $period->id)->orderBy('employee_id')->get();
        PayResult::query()->where('period_id', $period->id)->whereNotIn('employee_id', $inputs->pluck('employee_id'))->get()->each->delete();

        foreach ($inputs as $input) {
            $r = $this->calculator->calculate($period, $input->employee_id, $input->data, $adjustments->get($input->employee_id, collect()), $actor->getKey());
            PayResult::query()->updateOrCreate(['period_id' => $period->id, 'employee_id' => $input->employee_id], [
                'status' => $r['status'], 'gross' => (string) $r['gross'], 'deductions' => (string) $r['deductions'], 'net' => (string) $r['net'], 'employer' => (string) $r['employer'], 'lines' => $r['lines'], 'issues' => $r['issues'],
            ]);
        }

        $period->update(['status' => 'calculated', 'calculated_by' => $actor->getKey(), 'reviewed_by' => null, 'last_edited_by' => $actor->getKey()]);
    }

    private function review(User $actor, PayrollPeriod $period): void
    {
        if ($period->calculated_by === $actor->getKey()) {
            PayRules::fail('period', 'own');
        }

        $period->update(['status' => 'reviewed', 'reviewed_by' => $actor->getKey()]);
    }

    private function submit(User $actor, PayrollPeriod $period, string $key): void
    {
        $ok = PayResult::query()->where('period_id', $period->id)->where('status', 'ok')->get();

        if ($ok->isEmpty()) {
            PayRules::fail('period', 'nothing_payable');
        }

        $taxed = $ok->filter(fn (PayResult $r) => collect($r->lines)->contains('source', 'tax'))->pluck('employee_id')->all();

        if ($taxed !== [] && ! $this->tax->allReviewed($period->id, $taxed)) {
            PayRules::fail('period', 'tax_review');
        }

        $period->update(['last_edited_by' => $actor->getKey()]);
        $this->engine->submit($period, 'pay.run', $actor, 'PAYROLL '.$period->code, 'pay.engine.'.$key); // tanpa nominal
    }

    /** "Perubahan setelah approval membatalkan approval" (EX-PAY): hanya selama belum ada yang dibayar. */
    private function reopen(User $actor, PayrollPeriod $period, string $reason): void
    {
        if ($reason === '') {
            PayRules::fail('reason', 'reason');
        }

        if (Payment::query()->where('period_id', $period->id)->where('status', 'paid')->exists()) {
            PayRules::fail('period', 'paid');
        }

        if ($period->published_at !== null) {
            PayRules::fail('period', 'published');
        }

        // File bank yang sudah diunduh mungkin sudah ditransfer: Finance harus menyatakannya batal lebih dulu.
        if (Payment::query()->where('period_id', $period->id)->whereNotNull('exported_at')->exists()) {
            PayRules::fail('period', 'exported');
        }

        $this->archive->keep($period, 'reopen', (int) $actor->getKey());
        Payment::query()->where('period_id', $period->id)->delete(); // belum dibayar; salinannya ada di arsip
        $period->update(['status' => 'open', 'revision' => $period->revision + 1, 'approved_by' => null, 'approved_at' => null, 'reviewed_by' => null, 'last_edited_by' => $actor->getKey()]);
    }

    /** Finance menyatakan file bank yang diunduh tidak dipakai untuk transfer. */
    private function voidExport(User $actor, PayrollPeriod $period, string $reason): void
    {
        if ($reason === '') {
            PayRules::fail('reason', 'reason');
        }

        $exported = Payment::query()->where('period_id', $period->id)->where('status', 'pending')->whereNotNull('exported_at');

        if (! (clone $exported)->exists()) {
            PayRules::fail('period', 'not_exported');
        }

        $this->archive->keep($period, 'void_export', (int) $actor->getKey());
        $exported->update(['exported_at' => null, 'exported_by' => null]);
    }

    private function publish(PayrollPeriod $period): void
    {
        if ($period->published_at !== null) {
            PayRules::fail('period', 'published');
        }

        // Periode tertutup terkunci dari update biasa; publikasi hanya mengisi waktu terbit.
        PayrollPeriod::query()->whereKey($period->id)->update(['published_at' => now()]);
        $users = Employee::query()->whereIn('id', PayResult::query()->where('period_id', $period->id)->where('status', 'ok')->select('employee_id'))->whereNotNull('user_id')->pluck('user_id');
        $this->notifier->notify('pay.slip.published', $users->all(), [], ['route' => 'pay.mine'], 'pay.slip.'.$period->id); // tanpa nominal
    }

    private function prepare(PayrollPeriod $period): void
    {
        foreach (PayResult::query()->where('period_id', $period->id)->where('status', 'ok')->get() as $result) {
            if ((float) $result->net > 0) {
                Payment::query()->firstOrCreate(['period_id' => $period->id, 'employee_id' => $result->employee_id], ['reference' => 'PAY'.$period->id.'-'.$result->employee_id.'-R'.$period->revision, 'amount' => $result->net, 'status' => 'pending']);
            }
        }

        $period->update(['status' => 'payment_pending']);
    }
}
