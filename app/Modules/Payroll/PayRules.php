<?php

namespace App\Modules\Payroll;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Validation\ValidationException;

/** Kegagalan bersama dan hak field gaji/rekening (PRD aturan 1). Scope objek diperiksa pemanggil. */
class PayRules
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** Izin, scope, dan field harus berasal dari SATU penugasan yang sama: objeknya wajib diberikan. */
    public function field(User $actor, string $permission, object $object, string $field = 'employee.salary', string $level = 'view'): bool
    {
        return $this->evaluator->decide($actor, $permission, $object, null, ['field' => $field, 'level' => $level])->allowed;
    }

    /** Hanya untuk membuka halaman pencarian yang belum menampilkan data siapa pun. */
    public function holdsField(User $actor, string $permission, string $field = 'employee.salary'): bool
    {
        return $this->evaluator->decide($actor, $permission, null, null, ['field' => $field, 'level' => 'view'])->allowed;
    }

    /** Penyetuju harus boleh melihat nominal periode itu, lewat jalur persetujuan mana pun. */
    public function maySeeAmounts(User $actor, PayrollPeriod $period): bool
    {
        return $this->evaluator->simulate($actor, 'PAY.view', $period, null, ['field' => 'employee.salary', 'level' => 'view', 'ignore_mfa' => true])->allowed;
    }

    /** Orang yang membentuk angka periode: pembuat, penghitung, dan penambah atau pencabut komponen koreksi. @return list<int> */
    public function makers(PayrollPeriod $period): array
    {
        $adjustments = PayAdjustment::query()->where('period_id', $period->id)->get(['created_by', 'removed_by']);

        return $adjustments->pluck('created_by')->merge($adjustments->pluck('removed_by'))->push($period->created_by, $period->calculated_by)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** BR-PAY: pembayaran terpisah dari perhitungan dan persetujuan. */
    public function mayHandlePayment(User $actor, PayrollPeriod $period): bool
    {
        $request = ApprovalRequest::query()->where('subject_type', PayrollPeriod::class)->where('subject_id', $period->id)->where('status', 'approved')->latest('id')->value('id');
        $approvers = ApprovalDecision::query()->where('request_id', $request)->where('decision', 'approve')->pluck('actor_id')->push($period->approved_by)->filter()->map(fn ($id) => (int) $id);

        return ! $approvers->merge($this->makers($period))->contains((int) $actor->getKey());
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('pay::pay.errors.'.$key, $replace)]);
    }

    public static function amount(mixed $value, string $field): float
    {
        $text = str_replace(',', '.', trim((string) (is_scalar($value) ? $value : '')));

        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $text)) {
            self::fail($field, 'amount');
        }

        return (float) $text;
    }
}
