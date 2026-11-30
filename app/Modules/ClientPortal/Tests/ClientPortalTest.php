<?php

use App\Modules\Auth\Support\PortalResolver;
use App\Modules\ClientPortal\Models\Feedback;
use Illuminate\Support\Str;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\ClientPortalFixtures as C;
use Tests\Support\OrgFixtures;

beforeEach(function () {
    A::boot();
    $this->a = A::worker();
    $this->b = A::worker(AssignmentFixtures::slot());
    $this->pic = C::pic([['project', $this->a['placement']->project_id]]);
});

it('shows only the PIC project through page, filters, and export, without names or sensitive data (UAT-CPT)', function () {
    $mine = $this->a['employee'];
    $theirs = $this->b['employee'];
    $other = $this->b['placement']->project_id;
    expect(app(PortalResolver::class)->homeFor($this->pic))->toBe(route('cpt.home'));

    $this->actingAs($this->pic)->get('/client')->assertOk()->assertSee($mine->employee_number)->assertDontSee($theirs->employee_number)->assertDontSee($mine->full_name);
    $this->get('/client?project='.$other)->assertNotFound();
    $this->get('/client/export?project='.$other)->assertNotFound();
    $this->get('/client?site='.$this->b['placement']->site_id)->assertOk()->assertDontSee($theirs->employee_number);
    $csv = $this->get('/client/export')->assertOk()->streamedContent();
    expect($csv)->toContain($mine->employee_number)->not->toContain($theirs->employee_number)->not->toContain($mine->full_name);
});

it('shows nothing to a misconfigured company-wide grant', function () {
    $wide = C::pic([['company']]);

    $this->actingAs($wide)->get('/client')->assertOk()->assertSee(__('cpt::cpt.ui.no_project_title'))->assertDontSee($this->a['employee']->employee_number);
});

it('accepts feedback for an owned project and lets operations respond', function () {
    $project = $this->a['placement']->project_id;
    $this->actingAs($this->pic)->post('/client/feedback', ['project_id' => $project, 'rating' => '4', 'message' => 'Layanan baik', 'key' => (string) Str::uuid()])->assertRedirect();
    $this->post('/client/feedback', ['project_id' => $this->b['placement']->project_id, 'message' => 'x', 'key' => 'k2'])->assertNotFound();
    $feedback = Feedback::query()->sole();
    $ops = OrgFixtures::user(['CPT.view', 'CPT.review'], [['project', $project]])->fresh();
    $this->actingAs($ops)->get('/client-feedback')->assertOk()->assertSee('Layanan baik');
    $this->post('/client-feedback/'.$feedback->id, ['response' => 'Terima kasih', 'key' => 'k3'])->assertRedirect();
    $this->actingAs($this->pic)->get('/client')->assertSee('Terima kasih');
});
