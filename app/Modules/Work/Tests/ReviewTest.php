<?php

use App\Modules\Work\Models\WorkReportVersion;
use App\Modules\Work\WorkReportReader;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\WorkFixtures as F;

/* WRK-004 review dan revisi; UAT-WRK: yang dikembalikan tidak dipakai KPI; E2E-03: revisi menambah versi, riwayat tetap. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
    $this->report = F::submitted($this->me);
});

afterEach(fn () => Carbon::setTestNow());

function approvedFor($employee): array
{
    return app(WorkReportReader::class)->approved([$employee->id], S::day(-1), S::day(1))->all();
}

it('approves, and only then feeds the KPI reader', function () {
    expect(approvedFor($this->me['employee']))->toBe([]);
    $report = F::review($this->report);

    expect($report->getAttribute('status'))->toBe('approved')->and($report->current()->status)->toBe('approved')->and(approvedFor($this->me['employee']))->toHaveCount(1)
        ->and(approvedFor($this->me['employee'])[0]['answers']['penjualan'])->toEqual(12)->and(AuditLog::where('action', 'work.report.approved')->sole()->critical)->toBeTrue();
});

it('returns with a note; the revision is a new version and the old one stays', function () {
    expect(fn () => F::review($this->report, 'return', ''))->toThrow(ValidationException::class);
    F::review($this->report, 'return');
    expect($this->report->fresh()->getAttribute('status'))->toBe('returned')->and(approvedFor($this->me['employee']))->toBe([]);
    expect(fn () => F::submit($this->me, $this->report))->toThrow(ValidationException::class); // revisi dulu

    Carbon::setTestNow('2026-11-09 00:30:00'); // revisi tetap boleh walau jendela tanggal sudah lewat
    F::save($this->me, ['catatan' => 'Sudah diperbaiki', 'penjualan' => '15'], report: $this->report);
    $sent = F::submit($this->me, $this->report);
    [$one, $two] = WorkReportVersion::orderBy('revision')->get()->all();

    expect($sent->revision)->toBe(2)->and($sent->getAttribute('status'))->toBe('in_review')->and($one->status)->toBe('returned')->and($one->answers['penjualan'])->toEqual(12)
        ->and($two->answers['penjualan'])->toEqual(15)->and($two->photos)->toHaveCount(2)->and($one->photos)->toHaveCount(2);
});

it('closes a rejected report and allows a new one', function () {
    F::review($this->report, 'reject');

    expect($this->report->fresh()->active_key)->toBeNull()->and(F::save($this->me)['report']->id)->not->toBe($this->report->id);
});

it('never lets the owner review their own report', function () {
    Rbac::grant($this->me['user'], Rbac::role('self-review', ['PORTAL.management', 'WRK.view', 'WRK.review']));

    expect(fn () => F::review($this->report, actor: $this->me['user']))->toThrow(Exception::class)->and($this->report->fresh()->getAttribute('status'))->toBe('in_review');
});
