<?php

use App\Modules\Performance\Models\PerformanceReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Support\AttendanceFixtures;
use Tests\Support\OrgFixtures;
use Tests\Support\PerformanceFixtures as P;
use Tests\Support\Rbac;

/* UI-PER-01: alur lewat halaman, tombol sesuai tahap dan peran, dua bahasa. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::worker();
});

afterEach(fn () => Carbon::setTestNow());

function perVersion($test, string $url, string $action): string
{
    preg_match('#action="[^"]*'.preg_quote($action, '#').'".*?name="version" value="([a-f0-9]{64})"#s', $test->get($url)->assertOk()->getContent(), $m);

    return $m[1] ?? '';
}

it('runs from creation to publication through the pages', function () {
    $assessment = P::finalKpi($this->me);
    $key = fn () => (string) Str::uuid();

    $this->actingAs(P::admin())->get('/performance/create?period=2026-11')->assertOk()->assertSee($this->me['employee']->full_name);
    $this->post('/performance/create', ['assessment_ids' => [$assessment->id], 'key' => $key()])->assertSessionHasNoErrors();
    $review = PerformanceReview::sole();
    $page = "/performance/{$review->id}";
    $this->get('/performance/create?period=2026-11')->assertOk()->assertSee(__('per::per.ui.eligible_empty_title'));
    $this->post("{$page}/submit", ['version' => perVersion($this, $page, "{$page}/submit"), 'key' => $key()])->assertSessionHasNoErrors();

    $supervisor = P::supervisor();
    $this->actingAs($supervisor);
    $version = perVersion($this, $page, "{$page}/assessment");
    $this->post("{$page}/assessment", ['manual_score' => '88', 'manual_reason' => 'Konsisten', 'feedback' => 'Bagus', 'private_note' => 'Catatan atasan', 'evidence' => AttendanceFixtures::selfie(),
        'intent' => 'send', 'version' => $version, 'key' => $key()])->assertSessionHasNoErrors();
    $this->get($page)->assertOk()->assertSee('Konsisten')->assertSee(__('per::per.ui.evidence_open'))->assertDontSee(__('per::per.ui.approve'));
    $this->actingAs(P::viewer())->get($page)->assertOk()->assertSee('Konsisten')->assertDontSee('Catatan atasan')->assertDontSee(__('per::per.ui.evidence_open'));

    $hr = P::hr();
    $this->actingAs($hr)->get($page)->assertOk()->assertSee('Catatan atasan');
    $this->post("{$page}/decide", ['decision' => 'approve', 'version' => perVersion($this, $page, "{$page}/decide"), 'key' => $key()])->assertSessionHasNoErrors();
    $this->post("{$page}/publish", ['version' => perVersion($this, $page, "{$page}/publish"), 'key' => $key()])->assertSessionHasNoErrors();

    expect($review->fresh()->getAttribute('status'))->toBe('published');
    $this->get('/performance?period=2026-11')->assertOk()->assertSee('88')->assertSee($this->me['employee']->full_name);
    $this->get('/performance?period=2026-12')->assertOk()->assertSee(__('common.ui.empty_no_results_title'));
});

it('hides the content of a manager own review', function () {
    $review = P::reviewed($this->me);
    Rbac::grant($this->me['user'], Rbac::role('own-per', ['PORTAL.management', 'PER.view', 'PER.approve']));

    $this->actingAs($this->me['user'])->get("/performance/{$review->id}")->assertOk()->assertSee(__('per::per.ui.own_hidden'))
        ->assertDontSee('Disiplin dan target tercapai')->assertDontSee(__('per::per.ui.approve'));
    $this->get('/performance')->assertOk()->assertDontSee('80,00')->assertSee(__('per::per.ui.hidden'));
});

it('offers no approval to a contributor and renders in English', function () {
    $both = OrgFixtures::user(['PER.view', 'PER.assign', 'PER.approve']);
    $review = P::create([P::finalKpi($this->me)], $both);
    P::submit($review);
    P::assess($review);
    $both->forceFill(['locale' => 'en'])->save();

    $this->actingAs($both)->get("/performance/{$review->id}")->assertOk()->assertSee('You contributed to this review')->assertSee('Reviewed, awaiting approval')->assertDontSee('>Approve<', false);
});
