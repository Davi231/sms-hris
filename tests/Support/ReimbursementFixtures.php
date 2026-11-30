<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Reimbursement\Actions\SubmitClaim;
use App\Modules\Reimbursement\Database\Seeders\ReimbursementSeeder;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pembantu test REI. Nominal hanya contoh. */
final class ReimbursementFixtures
{
    public static function boot(): void
    {
        PayrollFixtures::boot();
        (new ReimbursementSeeder)->run();
        Storage::fake('reimbursement');
    }

    public static function employee(): Employee
    {
        $employee = PayrollFixtures::employee();
        $user = User::query()->findOrFail($employee->user_id);
        Rbac::grant($user, Rbac::role('rei-emp-'.$user->id, ['REI.view', 'REI.submit']), [['own']]);

        return $employee;
    }

    public static function user(Employee $employee): User
    {
        return User::query()->findOrFail($employee->user_id);
    }

    public static function approver(): User
    {
        return PayrollFixtures::actor(['REI.view', 'REI.approve']);
    }

    public static function finance(): User
    {
        return PayrollFixtures::actor(['REI.view', 'REI.payment', 'REI.configure']);
    }

    public static function payroll(): User
    {
        $user = PayrollFixtures::staff();
        Rbac::grant($user, Rbac::role('rei-pay-'.$user->id, ['REI.view']), [['company']]);

        return $user;
    }

    public static function file(string $content = 'bukti-1'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n% {$content}\n%%EOF");
    }

    /** @param array<string, mixed> $data */
    public static function claim(Employee $employee, array $data = []): ReimbursementClaim
    {
        return app(SubmitClaim::class)->handle(self::user($employee), $data + [
            'category_id' => ClaimCategory::query()->where('code', 'TRANSPORT')->sole()->id, 'expense_date' => '2026-11-01', 'amount' => '125000', 'description' => 'Ongkos perjalanan', 'evidence' => self::file(),
        ], (string) Str::uuid());
    }

    public static function decide(ReimbursementClaim $claim, ?User $actor = null, string $decision = 'approve'): void
    {
        $approval = ApprovalRequest::query()->where('subject_type', ReimbursementClaim::class)->where('subject_id', $claim->id)->where('status', 'in_review')->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::approver(), $decision, $decision === 'approve' ? null : 'Perbaiki', 'rd-'.uniqid());
    }
}
