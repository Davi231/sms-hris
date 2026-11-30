<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Work\Models\WorkReport;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\FormFixtures;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\WorkFixtures as F;

/* WRK-001 laporan harian sesuai penugasan, WRK-003 draf dan kirim (field wajib diperiksa saat kirim). */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function wrkErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates a draft on the template version of that date and keeps it when the template changes', function () {
    $report = F::save($this->me)['report'];
    FormFixtures::newDraft($this->me['template']);
    FormFixtures::publish($this->me['template'], S::day());

    expect($report->getAttribute('status'))->toBe('draft')->and($report->templateVersion->version)->toBe(1)->and($report->site_id)->toBe($this->me['slot']['site']->id)
        ->and($report->current()->answers)->toEqual(['catatan' => 'Ramai', 'penjualan' => 12])->and(F::save($this->me, ['catatan' => 'Diubah'], report: $report)['report']->template_version_id)->toBe($report->template_version_id);
});

it('keeps one report per template and date, and only for applicable templates', function () {
    $report = F::save($this->me)['report'];

    expect(wrkErrors(fn () => F::save($this->me)))->toHaveKey('work_date')
        ->and(wrkErrors(fn () => F::save(['template' => F::template(['code' => 'LAIN'])] + $this->me)))->toHaveKey('template_id')
        ->and(WorkReport::count())->toBe(1)->and($report->active_key)->not->toBeNull();
});

it('accepts today and one day back only', function () {
    Carbon::setTestNow('2026-11-04 00:30:00');

    expect(wrkErrors(fn () => F::save($this->me, date: S::day(-2))))->toHaveKey('work_date')->and(wrkErrors(fn () => F::save($this->me, date: S::day(1))))->toHaveKey('work_date')
        ->and(F::save($this->me, date: S::day(-1))['report'])->toBeInstanceOf(WorkReport::class);
});

it('saves what is valid in a draft and keeps the earlier value of what is not', function () {
    $report = F::save($this->me)['report'];
    $result = F::save($this->me, ['catatan' => 'Baru', 'penjualan' => '-5'], report: $report);

    expect(array_keys($result['errors']))->toBe(['penjualan'])->and($report->current()->answers)->toEqual(['catatan' => 'Baru', 'penjualan' => 12.0]);
});

it('checks required fields and photos only when sending, then locks that revision', function () {
    $report = F::save($this->me, ['catatan' => 'Ramai'])['report'];
    expect(array_keys(wrkErrors(fn () => F::submit($this->me, $report))))->toBe(['answers.penjualan', 'answers.foto']);

    F::save($this->me, report: $report);
    F::photos($this->me, $report, [F::photo(40), F::photo(41)]);
    $sent = F::submit($this->me, $report);

    expect($sent->getAttribute('status'))->toBe('in_review')->and($sent->current()->status)->toBe('submitted')->and(ApprovalRequest::where('transaction_type', 'wrk.report')->count())->toBe(1)
        ->and(fn () => $sent->current()->update(['answers' => []]))->toThrow(RecordLockedException::class)
        ->and(fn () => $sent->current()->photos->first()->delete())->toThrow(RecordLockedException::class)
        ->and(wrkErrors(fn () => F::save($this->me, report: $sent)))->toHaveKey('report');
});

it('refuses a first submission after the date window has passed', function () {
    $report = F::save($this->me)['report'];
    F::photos($this->me, $report, [F::photo(40), F::photo(41)]);
    Carbon::setTestNow('2026-11-05 00:30:00');

    expect(wrkErrors(fn () => F::submit($this->me, $report)))->toHaveKey('work_date');
});
