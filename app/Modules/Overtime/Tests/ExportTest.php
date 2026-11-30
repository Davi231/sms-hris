<?php

use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\ExportOvertime;
use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Overtime\OvertimeReader;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OvertimeFixtures as F;

/*
| OVT-004 ekspor payroll: hanya lembur terverifikasi dalam periode cut-off yang dipilih; sekali per lembur. UAT-OVT: lembur ditolak tidak masuk,
| ekspor yang diulang tidak menggandakan komponen. Hanya durasi: perhitungan upah milik PAY (DEC-04).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
    $this->me['employee']->update(['full_name' => '=Rumus Berbahaya']);
    $this->verified = F::approved($this->me);
    $this->rejected = F::request($this->me, 1);
    F::decide($this->rejected, 'reject');
    $this->unverified = F::approved($this->me, 2);
    F::workday($this->me, '19:00');
    F::realize($this->verified, $this->me['user']);
    F::verify($this->verified, null, 'verify', 15, 'Tambahan');
});

afterEach(fn () => Carbon::setTestNow());

function export($actor = null, array $filter = [], ?string $key = null): ?OvertimeExport
{
    return app(ExportOvertime::class)->handle($actor ?? F::payroll(), $filter + ['from' => '2026-11-01', 'to' => '2026-11-30'], $key ?? 'ex-'.uniqid());
}

it('exports only verified overtime, once, even when retried', function () {
    $payroll = F::payroll();
    $batch = export($payroll, [], 'same');

    expect($batch->item_count)->toBe(1)->and($batch->total_minutes)->toBe(135)->and($this->verified->fresh()->getAttribute('status'))->toBe('exported')->and($this->verified->fresh()->export_id)->toBe($batch->id)
        ->and($this->rejected->fresh()->export_id)->toBeNull()->and($this->unverified->fresh()->export_id)->toBeNull()
        ->and(export($payroll, [], 'same'))->toBeNull()->and(fn () => export($payroll))->toThrow(ValidationException::class)
        ->and(OvertimeExport::count())->toBe(1)->and(AuditLog::where('action', 'overtime.exported')->sole()->critical)->toBeTrue();

    $lines = app(ExportOvertime::class)->lines($batch);
    expect($lines)->toHaveCount(2)->and($lines[0])->toContain('batch_id', 'employee_number', 'verified_minutes')->and($lines[1])->toContain("'=Rumus Berbahaya", 135)
        ->and(app(ExportOvertime::class)->lines($batch->fresh()))->toBe($lines);
});

it('picks up later verifications in a new batch without repeating earlier ones', function () {
    export();
    Carbon::setTestNow('2026-11-04 12:00:00');
    F::realize($this->unverified, $this->me['user'], ['start_time' => '16:00', 'end_time' => '17:00', 'evidence' => A::selfie()]);
    F::verify($this->unverified);

    $second = export();
    expect($second->item_count)->toBe(1)->and($second->total_minutes)->toBe(60)->and(OvertimeRequest::whereNotNull('export_id')->count())->toBe(2);
});

it('respects the cut-off period and gives payroll only exported or verified minutes', function () {
    expect(fn () => export(null, ['from' => '2026-12-01', 'to' => '2026-12-31']))->toThrow(ValidationException::class)->and(fn () => export(null, ['from' => '2026-11-30', 'to' => '2026-11-01']))->toThrow(ValidationException::class);
    $read = app(OvertimeReader::class)->verified([$this->me['employee']->id], '2026-11-01', '2026-11-30');

    expect($read)->toHaveCount(1)->and($read->first()['minutes'])->toBe(135)->and($read->first()['date'])->toBe('2026-11-02');
});

it('needs the export permission and stays within its scope', function () {
    $site = $this->me['placement']->site_id;

    expect(fn () => export(F::viewer()))->toThrow(AuthorizationException::class)->and(fn () => export(F::supervisor()))->toThrow(AuthorizationException::class)
        ->and(fn () => export(F::payroll([['site', $site + 99]])))->toThrow(ValidationException::class)->and(export(F::payroll([['site', $site]]))->item_count)->toBe(1);
});

it('cannot be changed after export', function () {
    export();

    expect(fn () => app(CancelOvertime::class)->handle(F::supervisor(), $this->verified->fresh(), 'Batal', 'c1'))->toThrow(ValidationException::class);
});
