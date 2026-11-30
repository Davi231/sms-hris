<?php

use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Performance\PerformanceReader;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures;
use Tests\Support\PerformanceFixtures as P;

/* PER-003 approval dan publikasi; UAT-PER: employee hanya melihat hasil sendiri setelah publish. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::worker();
    $this->other = P::worker();
});

afterEach(fn () => Carbon::setTestNow());

it('shows nothing to the employee until published, then only their own', function () {
    $review = P::reviewed($this->me);
    $url = "/employee/performance/{$review->id}";
    $reader = fn () => app(PerformanceReader::class)->published([$this->me['employee']->id], '2026-11');

    $this->actingAs($this->me['user'])->get('/employee/performance')->assertOk()->assertSee(__('per::per.ui.mine_empty_title'));
    $this->get($url)->assertNotFound();
    P::decide($review);
    $this->actingAs($this->me['user'])->get($url)->assertNotFound(); // disetujui belum terbit
    expect(fn () => P::publish($review, P::supervisor()))->toThrow(AuthorizationException::class)->and($reader())->toHaveCount(0);

    P::publish($review);
    $this->actingAs($this->me['user'])->get('/employee/performance')->assertOk()->assertSee('November 2026')->assertSee('85')->assertSee('80,00');
    $this->get($url)->assertOk()->assertSee('Pertahankan pelayanan')->assertSee('Latihan produk')->assertSee('Disiplin dan target tercapai');
    $this->actingAs($this->other['user'])->get($url)->assertNotFound();
    $this->get('/employee/performance')->assertOk()->assertDontSee('November 2026');

    expect($reader()->first())->toMatchArray(['revision' => 1, 'kpi_total' => 80.0, 'manual_score' => 85.0]);
});

it('never sends private notes, evidence, or calculation notes to the employee', function () {
    $review = P::create([P::finalKpi($this->me)]);
    P::submit($review);
    P::assess($review, ['private_note' => 'Rahasia reviewer', 'evidence' => AttendanceFixtures::selfie()]);
    P::decide($review);
    P::publish($review);

    $this->actingAs($this->me['user'])->get("/employee/performance/{$review->id}")->assertOk()
        ->assertDontSee('Rahasia reviewer')->assertDontSee('Dari catatan penjualan')->assertDontSee('evidence');
});

it('publishes only what is approved, locks it, audits it, and notifies without numbers', function () {
    $review = P::reviewed($this->me);
    expect(fn () => P::publish($review))->toThrow(ValidationException::class);
    P::decide($review);
    $hr = P::hr();
    P::publish($review, $hr);
    $version = $review->fresh()->current();
    $message = InboxMessage::where('event_key', 'per.review.published')->sole();

    expect($review->fresh()->getAttribute('status'))->toBe('published')->and($review->fresh()->published_revision)->toBe(1)->and($version->published_by)->toBe($hr->id)
        ->and(fn () => $version->update(['manual_score' => 1]))->toThrow(RecordLockedException::class)
        ->and(fn () => P::publish($review, $hr))->toThrow(ValidationException::class)
        ->and(AuditLog::where('action', 'performance.review.published')->sole()->critical)->toBeTrue()
        ->and($message->recipient_id)->toBe($this->me['user']->id)->and($message->params)->toBeNull()->and($message->link_route)->toBe('per.mine')
        ->and(__('ntf::ntf.events.per.review.published.body'))->not->toMatch('/\d/');
});

it('links from the employee KPI page only once published', function () {
    $review = P::reviewed($this->me);
    $kpi = "/employee/kpi/{$review->kpi_assessment_id}";
    $link = "/employee/performance/{$review->id}";

    $this->actingAs($this->me['user'])->get($kpi)->assertOk()->assertSee(__('kpi::kpi.ui.published_later'))->assertDontSee($link);
    P::decide($review);
    P::publish($review);
    $this->actingAs($this->me['user'])->get($kpi)->assertOk()->assertSee($link)->assertDontSee(__('kpi::kpi.ui.published_later'));
    $this->get('/employee/kpi')->assertOk()->assertSee(__('per::per.ui.mine_link'));
});
