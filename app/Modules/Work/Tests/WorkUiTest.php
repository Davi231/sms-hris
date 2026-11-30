<?php

use App\Modules\Work\Models\WorkReport;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Support\AttendanceFixtures;
use Tests\Support\OrgFixtures;
use Tests\Support\Rbac;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\WorkFixtures as F;

/* UI-WRK-01: portal Employee (isi, foto, kirim) dan Management (WRK-005 rekap, filter, review, ekspor). */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker(['name' => 'Site Alfa']);
    $this->me['employee']->update(['full_name' => 'Andi Satu']);
});

afterEach(fn () => Carbon::setTestNow());

it('fills one form with photos, keeps the draft when something is missing, then sends it', function () {
    $user = $this->me['user'];
    $query = ['template' => $this->me['template']->id, 'date' => S::day()];
    $this->actingAs($user)->get(route('employee.home'))->assertSee('href="'.route('wrk.mine').'"', false);
    $this->actingAs($user)->get(route('wrk.mine'))->assertOk()->assertSee('Laporan SPG')->assertSee(__('wrk::wrk.ui.fill'))->assertSee(__('wrk::wrk.ui.recent_empty'));
    $form = $this->get(route('wrk.mine.form', $query))->getContent();
    // Field angka wajib tetap bertanda wajib, tanpa menghalangi simpan draf.
    expect($form)->toMatch('/for="f-penjualan"[^>]*>\s*Penjualan\s*<span class="text-danger"/')->and($form)->not->toMatch('/id="f-penjualan"[^>]*\srequired/');
    $this->get(route('wrk.mine.form', $query))->assertOk()->assertSee('name="answers[catatan]"', false)->assertSee('name="photos[foto][]"', false)->assertSee('enctype="multipart/form-data"', false);

    $bad = UploadedFile::fake()->createWithContent('rusak.jpg', 'x');
    $this->post(route('wrk.mine.store'), ['template_id' => $this->me['template']->id, 'work_date' => S::day(), 'answers' => ['catatan' => 'Ramai'], 'photos' => ['foto' => [F::photo(40), $bad]], 'intent' => 'save', 'key' => 'a1'])
        ->assertSessionHas('feedback.type', 'success')->assertSessionHas('work_warnings');
    $report = WorkReport::sole();
    $this->get(route('wrk.mine.form', $query))->assertRedirect(route('wrk.mine.show', $report));
    $html = $this->get(route('wrk.mine.show', $report))->assertSee('name="remove[]"', false)->getContent();
    preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $version);

    $this->post(route('wrk.mine.update', $report), ['answers' => ['catatan' => 'Ramai'], 'intent' => 'submit', 'version' => $version[1], 'key' => 'a2'])
        ->assertRedirect(route('wrk.mine.show', $report))->assertSessionHasErrors(['answers.penjualan', 'answers.foto'])->assertSessionHas('feedback.type', 'info');

    $fresh = $report->fresh();
    $this->post(route('wrk.mine.update', $report), ['answers' => ['catatan' => 'Ramai', 'penjualan' => '9'], 'photos' => ['foto' => [F::photo(41)]], 'intent' => 'submit', 'version' => RecordVersion::of($fresh, $fresh->current()), 'key' => 'a3'])
        ->assertSessionHas('feedback.message', __('wrk::wrk.ui.submitted_ok'));
    $this->get(route('wrk.mine.show', $report))->assertSee(__('wrk::wrk.status.in_review'))->assertSee('Ramai')->assertDontSee('name="answers[catatan]"', false);
});

it('explains empty and unlinked states', function () {
    $this->actingAs($this->me['user'])->get(route('wrk.mine', ['date' => S::day(-1)]))->assertSee(__('wrk::wrk.ui.no_form_title'));
    $user = AttendanceFixtures::portalUser();
    Rbac::grant($user, Rbac::role('wk-'.$user->id, ['WRK.view', 'WRK.submit']), [['own']]);
    $this->actingAs($user)->get(route('wrk.mine'))->assertSee(__('wrk::wrk.ui.unlinked_title'));
});

it('lists with filters and recap, and reviews from the detail page with photos', function () {
    $viewer = F::viewer();
    $this->actingAs($viewer)->get(route('wrk.index'))->assertOk()->assertSee(__('wrk::wrk.ui.empty_title'))->assertSee('href="'.route('wrk.index').'"', false)->assertDontSee(__('wrk::wrk.ui.export'));

    $report = F::submitted($this->me);
    $this->actingAs($viewer)->get(route('wrk.index', ['search' => 'andi', 'status' => 'in_review', 'from' => S::day(), 'to' => S::day(), 'site' => $this->me['slot']['site']->id]))
        ->assertSee($report->number())->assertSee('data-recap="in_review"', false);
    $this->get(route('wrk.index', ['status' => 'approved']))->assertSee(__('common.ui.empty_no_results_title'));

    $html = $this->get(route('wrk.show', $report))->assertOk()->assertSee('Ramai')->assertSee(__('wrk::wrk.ui.photo_count', ['count' => 2]))->assertDontSee($report->current()->photos->first()->path)->getContent();
    preg_match('#<img src="([^"]+)"#', $html, $img);
    $url = html_entity_decode($img[1]);
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(AuditLog::where('action', 'work.photo.viewed')->count())->toBe(1);
    Carbon::setTestNow(Carbon::now()->addMinutes(6));
    $this->get($url)->assertForbidden();

    $supervisor = F::supervisor();
    $html = $this->actingAs($supervisor)->get(route('wrk.show', $report))->assertSee('action="'.route('wrk.review', $report).'"', false)->getContent();
    preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $version);
    $this->post(route('wrk.review', $report), ['decision' => 'return', 'reason' => 'Foto kurang jelas', 'version' => $version[1], 'key' => 'r1'])->assertSessionHas('feedback.type', 'success');
    $this->get(route('wrk.show', $report))->assertSee(__('wrk::wrk.status.returned'))->assertSee('Foto kurang jelas')->assertDontSee('action="'.route('wrk.review', $report).'"', false);
});

it('exports the recap with answers for those allowed', function () {
    $report = F::review(F::submitted($this->me));
    $exporter = OrgFixtures::user(['WRK.view', 'WRK.export']);

    $csv = $this->actingAs($exporter)->get(route('wrk.export', ['status' => 'approved']))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toContain($report->number(), 'Andi Satu', 'Catatan: Ramai', 'Penjualan: 12', 'Foto: 2 foto')->and(AuditLog::where('action', 'work.report.exported')->count())->toBe(1);
});
