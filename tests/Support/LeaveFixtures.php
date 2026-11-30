<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Leave\Actions\GrantLeaveBalance;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Leave\Database\Seeders\LeaveSeeder;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Facades\Storage;

/** Pembantu test LEV: jenis dan saldo contoh (bukan kebijakan client), karyawan berakun, pengajuan, dan keputusan. 2026-11-02 = Senin. */
final class LeaveFixtures
{
    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new LeaveSeeder)->run();
        Storage::fake('leave');
    }

    /** @return array<string, mixed> karyawan berakun yang juga boleh mengajukan cuti */
    public static function worker(?array $slot = null): array
    {
        $worker = AttendanceFixtures::worker($slot);
        Rbac::grant($worker['user'], Rbac::role('lev-emp-'.$worker['user']->id, ['LEV.submit', 'LEV.view']), [['own']]);

        return $worker;
    }

    public static function hr(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['LEV.view', 'LEV.create', 'LEV.update', 'LEV.submit'], $scopes);
    }

    public static function supervisor(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['LEV.view', 'LEV.review'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['LEV.view'], $scopes);
    }

    public static function type(array $data = [], ?User $actor = null): LeaveType
    {
        return app(SaveLeaveType::class)->handle($actor ?? self::hr(), null, $data + ['code' => 'CT'.random_int(1000, 999999), 'name' => 'Cuti Contoh', 'uses_balance' => true, 'requires_attachment' => false, 'is_paid' => true], 'ty-'.uniqid());
    }

    public static function balance(array $worker, LeaveType $type, int $days = 12, string $from = '2026-01-01', string $to = '2026-12-31'): LeaveBalance
    {
        app(GrantLeaveBalance::class)->handle(self::hr(), ['employee_ids' => [$worker['employee']->id], 'leave_type_id' => $type->id, 'period_start' => $from, 'period_end' => $to, 'days' => $days, 'reason' => 'Saldo contoh'], 'gr-'.uniqid());

        return LeaveBalance::where('employee_id', $worker['employee']->id)->where('leave_type_id', $type->id)->latest('id')->firstOrFail();
    }

    /** @return array{entitled: int, reserved: int, used: int, available: int} */
    public static function summary(LeaveBalance $balance): array
    {
        return app(LeaveLedger::class)->summary($balance);
    }

    public static function request(array $worker, LeaveType $type, int $from = 1, int $to = 2, array $data = [], ?User $actor = null, ?string $key = null): ?LeaveRequest
    {
        return app(SubmitLeaveRequest::class)->handle($actor ?? $worker['user'], null, $data + ['employee_id' => $worker['employee']->id, 'leave_type_id' => $type->id, 'start_date' => ShiftFixtures::day($from),
            'end_date' => ShiftFixtures::day($to), 'reason' => 'Keperluan keluarga'], $key ?? 'lr-'.uniqid());
    }

    public static function decide(LeaveRequest $request, string $decision = 'approve', ?User $actor = null): void
    {
        $approval = ApprovalRequest::where('transaction_type', 'lev.request')->where('subject_id', $request->id)->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::supervisor(), $decision, 'Catatan keputusan', 'ld-'.uniqid());
    }
}
