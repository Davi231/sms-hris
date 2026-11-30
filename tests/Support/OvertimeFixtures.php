<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Overtime\Actions\RealizeOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Modules\Overtime\Database\Seeders\OvertimeSeeder;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Pembantu test OVT. Waktu bawaan 2026-11-02 00.30 UTC = 07.30 WIB (Senin); shift contoh 08.00-16.00, lembur contoh 16.00-18.00.
 */
final class OvertimeFixtures
{
    public static function boot(): void
    {
        LeaveFixtures::boot();
        (new OvertimeSeeder)->run();
        Storage::fake('overtime');
    }

    /** @return array<string, mixed> karyawan berakun yang juga boleh mengajukan lembur */
    public static function worker(?array $slot = null): array
    {
        $worker = LeaveFixtures::worker($slot);
        Rbac::grant($worker['user'], Rbac::role('ovt-emp-'.$worker['user']->id, ['OVT.submit', 'OVT.view']), [['own']]);

        return $worker;
    }

    public static function supervisor(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['OVT.view', 'OVT.review'], $scopes);
    }

    public static function payroll(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['OVT.view', 'OVT.export'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['OVT.view'], $scopes);
    }

    public static function request(array $worker, int $day = 0, string $start = '16:00', string $end = '18:00', array $data = [], ?string $key = null): ?OvertimeRequest
    {
        return app(SubmitOvertime::class)->handle($worker['user'], null, $data + ['work_date' => ShiftFixtures::day($day), 'start_time' => $start, 'end_time' => $end, 'reason' => 'Serah terima'], $key ?? 'ot-'.uniqid());
    }

    public static function decide(OvertimeRequest $request, string $decision = 'approve', ?User $actor = null): void
    {
        $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $request->id)->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::supervisor(), $decision, 'Catatan keputusan', 'od-'.uniqid());
    }

    public static function approved(array $worker, int $day = 0, string $start = '16:00', string $end = '18:00'): OvertimeRequest
    {
        $request = self::request($worker, $day, $start, $end);
        self::decide($request);

        return $request->fresh();
    }

    public static function realize(OvertimeRequest $request, User $actor, array $data = []): ?OvertimeRequest
    {
        return app(RealizeOvertime::class)->handle($actor, $request->fresh(), $data, 'or-'.uniqid());
    }

    public static function verify(OvertimeRequest $request, ?User $actor = null, string $decision = 'verify', int $extra = 0, ?string $note = null): ?OvertimeRequest
    {
        return app(VerifyOvertime::class)->handle($actor ?? self::supervisor(), $request->fresh(), $decision, $extra, $note, 'ov-'.uniqid(), RecordVersion::of($request->fresh()->withoutRelations()));
    }

    /** Hari kerja penuh: clock in 07.30, clock out pada jam WIB yang diminta pada hari itu. Waktu test dipindah ke jam keluar. */
    public static function workday(array $worker, string $out = '19:00'): void
    {
        AttendanceFixtures::shift($worker);
        AttendanceFixtures::clock($worker);
        Carbon::setTestNow(Carbon::parse(ShiftFixtures::day().' '.$out, 'Asia/Jakarta')->utc());
        AttendanceFixtures::clock($worker, 'out');
    }
}
