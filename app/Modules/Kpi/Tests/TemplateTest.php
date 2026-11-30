<?php

use App\Modules\Kpi\Actions\ActivateKpiVersion;
use App\Modules\Kpi\Actions\CreateKpiTemplate;
use App\Modules\Kpi\Actions\DiscardKpiDraft;
use App\Modules\Kpi\Actions\RemoveKpiIndicator;
use App\Modules\Kpi\Actions\RetireKpiTemplate;
use App\Modules\Kpi\Actions\StartKpiDraft;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\KpiFixtures as K;
use Tests\Support\WorkFixtures;

/* KPI-001 template indikator: bobot total 100%, satuan, arah, sumber; versi aktif tidak berubah (UAT-KPI). */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
});

afterEach(fn () => Carbon::setTestNow());

function kpiActivate($template): mixed
{
    return app(ActivateKpiVersion::class)->handle(K::admin(), $template->fresh()->draft(), 'Aktifkan', 'a-'.uniqid());
}

it('rejects activation unless the weights total exactly 100%', function (array $weights) {
    $template = K::draftTemplate(array_map(fn ($w) => ['weight' => $w], $weights));

    expect(fn () => kpiActivate($template))->toThrow(ValidationException::class)->and($template->fresh()->status)->toBe('draft');
})->with([[['40', '20']], [['60', '40.01']], [['99.99']]]);

it('activates a 100% draft, locks it, and records the weights', function () {
    $template = K::draftTemplate([['weight' => '33.33'], ['weight' => '33.33'], ['weight' => '33.34']]);
    $version = kpiActivate($template);

    expect($version->status)->toBe('active')->and($template->fresh()->status)->toBe('active')->and(AuditLog::where('action', 'kpi.version.activated')->sole()->critical)->toBeTrue()
        ->and(fn () => $version->fresh()->update(['name' => 'ubah']))->toThrow(RecordLockedException::class)
        ->and(fn () => K::addIndicator($template))->toThrow(Error::class); // tidak ada draf lagi
});

it('changes weights only through a new version that keeps indicator keys', function () {
    $template = K::template([['weight' => '70', 'name' => 'Penjualan'], ['weight' => '30', 'name' => 'Kunjungan']]);
    $first = $template->activeVersion();
    $draft = app(StartKpiDraft::class)->handle(K::admin(), $template, 'd1');

    expect($draft->version)->toBe(2)->and($draft->indicators->pluck('key')->all())->toBe(['penjualan', 'kunjungan'])->and($template->fresh()->activeVersion()->id)->toBe($first->id);
    app(RemoveKpiIndicator::class)->handle(K::admin(), $draft->indicators->last(), 'r1');
    expect($first->indicators()->count())->toBe(2);
    app(DiscardKpiDraft::class)->handle(K::admin(), $draft->fresh(), 'Batal', 'x1');
    expect($template->fresh()->draft())->toBeNull()->and($template->fresh()->activeVersion()->id)->toBe($first->id);
});

it('validates each indicator and its data source', function (array $data, string $field) {
    $template = K::draftTemplate([]);

    try {
        K::addIndicator($template, $data);
        $this->fail('harus ditolak');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
})->with([
    'bobot nol' => [['weight' => '0'], 'weight'], 'bobot lebih 100' => [['weight' => '101'], 'weight'], 'tiga desimal' => [['weight' => '10.005'], 'weight'],
    'arah asing' => [['direction' => 'sideways'], 'direction'], 'sumber asing' => [['source' => 'magic'], 'source'],
    'laporan tanpa formulir' => [['source' => 'report_count'], 'form_field'], 'total tanpa isian angka' => [['source' => 'report_sum', 'form_field' => '99:x'], 'form_field'],
]);

it('accepts only a published number field as a total source', function () {
    $form = WorkFixtures::template();
    $template = K::draftTemplate([]);

    expect(fn () => K::addIndicator($template, ['source' => 'report_sum', 'form_field' => $form->id.':catatan']))->toThrow(ValidationException::class);
    $sum = K::addIndicator($template, ['source' => 'report_sum', 'form_field' => $form->id.':penjualan']);
    $count = K::addIndicator($template, ['source' => 'report_count', 'form_field' => (string) $form->id]);

    expect([$sum->form_template_id, $sum->field_key, $count->field_key])->toBe([$form->id, 'penjualan', null]);
});

it('needs company-wide KPI.configure and a unique code', function () {
    $data = ['code' => 'KPI-A', 'name' => 'A'];

    expect(fn () => app(CreateKpiTemplate::class)->handle(K::viewer(), $data, 'c1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateKpiTemplate::class)->handle(K::admin([['site', 999]]), $data, 'c2'))->toThrow(AuthorizationException::class);
    app(CreateKpiTemplate::class)->handle(K::admin(), $data, 'c3');
    expect(fn () => app(CreateKpiTemplate::class)->handle(K::admin(), $data, 'c4'))->toThrow(ValidationException::class);
});

it('stops a retired template from taking new assignments', function () {
    $template = K::template();
    app(RetireKpiTemplate::class)->handle(K::admin(), $template, 'Diganti', 'rt');

    expect($template->fresh()->status)->toBe('retired')->and(fn () => K::assign(K::worker(), $template->fresh()))->toThrow(ValidationException::class);
});
