<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Kpi\KpiReader;
use App\Modules\Performance\PerformanceReader;
use App\Modules\Work\Models\WorkReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\FormFixtures as F;
use Tests\Support\KpiFixtures as K;
use Tests\Support\PerformanceFixtures as P;
use Tests\Support\WorkFixtures as W;

/*
| Gerbang Fase 3, alur FRM -> WRK -> KPI -> PER dalam satu skenario (E2E-03, UAT-FRM, UAT-WRK, UAT-PER):
| SPG mengirim laporan berfoto; unggahan gagal tidak membuat status terkirim; revisi menambah versi; hanya laporan disetujui memasok KPI;
| hasil final dinilai, disetujui, lalu dipublikasikan; karyawan baru melihatnya sesudah terbit.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('carries an approved field report all the way to a published review (E2E-03)', function () {
    $spg = P::worker();
    $spg['template'] = W::template();
    F::assign($spg['template'], 'project', $spg['slot']['project']->id);
    $kpiTemplate = K::template([['name' => 'Penjualan', 'source' => 'report_sum', 'form_field' => $spg['template']->id.':penjualan']]);
    $assessment = K::assign($spg, $kpiTemplate, [40]);

    // Hari 1: satu foto gagal; yang sah tetap tersimpan, laporan tidak terkirim.
    $first = W::save($spg, ['catatan' => 'Ramai', 'penjualan' => '20'])['report'];
    $upload = W::photos($spg, $first, [W::photo(40), UploadedFile::fake()->createWithContent('rusak.jpg', 'bukan gambar')]);
    expect($upload['added'])->toBe(1)->and($upload['failed'])->toHaveCount(1);
    expect(fn () => W::submit($spg, $first))->toThrow(ValidationException::class)->and($first->fresh()->getAttribute('status'))->toBe('draft')
        ->and(ApprovalRequest::where('subject_type', WorkReport::class)->count())->toBe(0);

    // Unggah ulang yang gagal, kirim, dikembalikan, direvisi, disetujui: dua versi.
    W::photos($spg, $first, [W::photo(41)]);
    W::submit($spg, $first);
    W::review($first, 'return');
    W::save($spg, ['catatan' => 'Angka diperbaiki', 'penjualan' => '25'], report: $first);
    W::submit($spg, $first);
    W::review($first);
    expect($first->fresh()->versions->pluck('status')->all())->toBe(['returned', 'approved'])->and($first->fresh()->versions->first()->answers['penjualan'])->toEqual(20);

    // Template versi 2 terbit; laporan lama tetap pada versi 1 (UAT-FRM).
    F::newDraft($spg['template']);
    F::publish($spg['template'], '2026-11-03');
    expect($first->fresh()->templateVersion->version)->toBe(1);

    // Hari 2 disetujui, hari 3 ditolak: hanya yang disetujui dihitung (UAT-WRK).
    Carbon::setTestNow('2026-11-03 00:30:00');
    W::review(W::submitted($spg, '2026-11-03'));
    Carbon::setTestNow('2026-11-04 00:30:00');
    $third = W::submitted($spg, '2026-11-04');
    W::review($third, 'reject');

    K::closePeriod();
    $result = K::calculate($assessment);
    // 25 (revisi disetujui) + 12 (hari 2) = 37 dari target 40.
    expect($result->lines[0]['actual'])->toEqual(37)->and($result->total)->toBe(92.5)->and($result->lines[0]['detail']['approved'])->toBe(2);
    K::submit($assessment);
    expect(app(KpiReader::class)->final([$spg['employee']->id], '2026-11'))->toHaveCount(0);
    K::review($assessment);

    $review = P::create([$assessment->fresh()]);
    P::submit($review);
    P::assess($review, ['manual_score' => '90']);
    P::decide($review);
    $page = "/employee/performance/{$review->id}";
    $this->actingAs($spg['user'])->get($page)->assertNotFound();
    P::publish($review);

    $this->actingAs($spg['user'])->get($page)->assertOk()->assertSee('92,50')->assertSee('90');
    expect(app(PerformanceReader::class)->published([$spg['employee']->id], '2026-11')->first())->toMatchArray(['kpi_total' => 92.5, 'manual_score' => 90.0]);
});
