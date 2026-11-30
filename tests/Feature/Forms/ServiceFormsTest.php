<?php

use App\Modules\Asset\Models\Asset;
use App\Modules\Asset\Models\Handover;
use App\Modules\Billing\Models\Invoice;
use App\Modules\ClientPortal\Models\Feedback;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Modules\Report\Models\ReportExport;
use App\Modules\Training\Models\Course;
use App\Modules\Training\Models\Session;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\BillingFixtures as B;
use Tests\Support\ClientPortalFixtures as C;
use Tests\Support\Forms as F;
use Tests\Support\HelpdeskFixtures as H;
use Tests\Support\OffboardingFixtures as O;
use Tests\Support\OrgFixtures;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\ReimbursementFixtures as R;

/* Setiap formulir Fase 6 dan 7 ditekan dari halaman yang tampil, lalu hasilnya diperiksa. */

afterEach(fn () => Carbon::setTestNow());

$pdf = fn (string $text = 'x') => UploadedFile::fake()->createWithContent('berkas.pdf', "%PDF-1.4\n% {$text}\n%%EOF");

it('submits every helpdesk and report form', function () use ($pdf) {
    H::boot();
    Storage::fake('report');
    $owner = H::employee()['user']->fresh();
    $agent = H::agent()->fresh();
    $admin = OrgFixtures::user(['HLP.configure'])->fresh();

    $this->actingAs($admin);
    F::ok($this, '/helpdesk/categories', '/helpdesk/categories', ['code' => 'PARKIR', 'name' => 'Parkir', 'queue' => 'general', 'default_priority' => 'low', 'status' => 'active', 'resolve_hours' => '24']);
    $category = TicketCategory::query()->where('code', 'PARKIR')->sole();
    F::ok($this, '/helpdesk/categories', "/helpdesk/categories/{$category->id}", ['name' => 'Parkir kantor']);
    expect($category->fresh()->name)->toBe('Parkir kantor');

    $this->actingAs($owner);
    F::ok($this, '/employee/helpdesk/create', '/employee/helpdesk', ['category_id' => (string) $category->id, 'subject' => 'Kartu parkir', 'message' => 'Mohon bantuan', 'attachment' => $pdf()]);
    $ticket = Ticket::query()->sole();
    $mine = "/employee/helpdesk/{$ticket->id}";
    $this->get("{$mine}/attachments/{$ticket->messages()->sole()->id}")->assertOk();
    $queue = "/helpdesk/{$ticket->id}";
    F::ok($this, $mine, "{$mine}/reply", ['message' => 'Tambahan info']);
    $this->actingAs($agent);
    F::ok($this, $queue, "{$queue}/assign", ['assignee_id' => (string) $agent->id, 'priority' => 'high']);
    F::ok($this, $queue, "{$queue}/reply", ['message' => 'Sedang diproses', 'need_info' => '1']);
    F::ok($this, $queue, "{$queue}/escalate", ['reason' => 'Mendesak']);
    F::ok($this, $queue, "{$queue}/resolve", ['reason' => 'Kartu dikirim']);
    $this->actingAs($owner);
    F::ok($this, $mine, "{$mine}/reopen", ['reason' => 'Belum sampai']);
    $this->actingAs($agent);
    F::ok($this, $queue, "{$queue}/resolve", ['reason' => 'Sudah diterima']);
    F::ok($this, $queue, "{$queue}/reopen", ['reason' => 'Salah kirim']);
    F::ok($this, $queue, "{$queue}/resolve", ['reason' => 'Dikirim ulang']);
    F::ok($this, $queue, "{$queue}/close");
    expect($ticket->fresh()->status)->toBe('closed');

    $reporter = OrgFixtures::user(['RPT.view', 'RPT.export'])->fresh();
    $this->actingAs($reporter);

    foreach (['workforce', 'attendance'] as $type) {
        F::ok($this, "/reports?type={$type}", '/reports/exports');
    }

    expect(ReportExport::query()->pluck('status')->all())->toBe(['ready', 'ready']);
});

it('submits every reimbursement form', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    R::boot();
    $employee = R::employee();
    $owner = R::user($employee)->fresh();
    $approver = R::approver()->fresh();
    $finance = R::finance()->fresh();
    $payroll = R::payroll()->fresh();

    $this->actingAs($finance);
    F::ok($this, '/reimbursements/categories', '/reimbursements/categories', ['code' => 'PARKIR', 'name' => 'Parkir', 'limit_amount' => '50000']);
    $category = ClaimCategory::query()->where('code', 'PARKIR')->sole();
    F::ok($this, '/reimbursements/categories', "/reimbursements/categories/{$category->id}", ['limit_amount' => '60000', 'effective_from' => '2026-11-02']);
    expect($category->limits()->count())->toBe(2);

    $submit = function (string $file) use ($owner, $category) {
        $this->actingAs($owner);
        F::ok($this, '/employee/reimbursements/create', '/employee/reimbursements', ['category_id' => (string) $category->id, 'expense_date' => '2026-11-01', 'amount' => '40000', 'description' => 'Parkir', 'evidence' => R::file($file)]);

        return ReimbursementClaim::query()->latest('id')->firstOrFail();
    };
    $decide = function (ReimbursementClaim $claim, string $decision, ?string $reason = null) use ($approver) {
        $this->actingAs($approver);
        F::ok($this, "/reimbursements/{$claim->id}", "/reimbursements/{$claim->id}/decide", ['decision' => $decision] + ($reason ? ['reason' => $reason] : []));
    };
    $step = function ($actor, ReimbursementClaim $claim, string $name, array $fill = []) {
        $this->actingAs($actor);
        F::ok($this, "/reimbursements/{$claim->id}", "/reimbursements/{$claim->id}/{$name}", $fill);
    };

    $first = $submit('a');
    $decide($first, 'return', 'Foto buram');
    $this->actingAs($owner);
    F::ok($this, "/employee/reimbursements/{$first->id}", "/employee/reimbursements/{$first->id}", ['amount' => '35000', 'evidence' => R::file('a2')]);
    $decide($first, 'approve');
    $step($finance, $first, 'finance');
    $step($finance, $first, 'detach');
    $step($finance, $first, 'finance');
    $step($finance, $first, 'paid', ['reference' => 'TRF-1']);

    $second = $submit('b');
    $this->actingAs($owner);
    F::ok($this, "/employee/reimbursements/{$second->id}", "/employee/reimbursements/{$second->id}/cancel", ['reason' => 'Batal']);

    $third = $submit('c');
    $decide($third, 'approve');
    $step($approver, $third, 'revoke', ['reason' => 'Keliru setuju']);

    $fourth = $submit('d');
    $decide($fourth, 'approve');
    P::salary($employee, 'GAJI | Gaji pokok | basic | 4000000 | ya');
    $period = P::period('2026-11');
    $step($payroll, $fourth, 'payroll', ['period_id' => (string) $period->id]);
    $this->actingAs($payroll);
    $component = PayAdjustment::query()->sole();
    F::ok($this, "/payroll/{$period->id}", "/payroll/{$period->id}/adjustments", [], ['remove' => $component->id]);
    $step($payroll, $fourth, 'detach');

    expect(ReimbursementClaim::query()->orderBy('id')->pluck('status')->all())->toBe(['paid', 'cancelled', 'cancelled', 'approved'])->and(PayrollPeriod::count())->toBe(1);
});

it('submits every asset, training, and client portal form', function () use ($pdf) {
    Carbon::setTestNow('2026-11-10 02:00:00');
    A::boot();
    Storage::fake('asset');
    Storage::fake('training');
    $worker = A::worker();
    $number = $worker['employee']->employee_number;
    $site = (string) $worker['placement']->site_id;
    $ga = OrgFixtures::user(['AST.view', 'AST.manage'])->fresh();

    $this->actingAs($ga);
    F::ok($this, '/assets', '/assets', ['code' => 'HT-1', 'name' => 'Radio', 'type' => 'Radio', 'kind' => 'unit', 'site_id' => $site]);
    F::ok($this, '/assets', '/assets', ['code' => 'SRG-1', 'name' => 'Seragam', 'type' => 'Seragam', 'kind' => 'consumable', 'site_id' => $site]);
    [$radio, $shirt] = Asset::query()->orderBy('id')->get()->all();
    F::ok($this, "/assets/{$radio->id}", "/assets/{$radio->id}", ['name' => 'Radio HT']);
    F::ok($this, "/assets/{$shirt->id}", "/assets/{$shirt->id}/stock", ['change' => '5', 'reason' => 'Pembelian']);
    F::ok($this, "/assets/{$shirt->id}", "/assets/{$shirt->id}/handover", ['employee_number' => $number, 'quantity' => '2']);
    F::ok($this, "/assets/{$radio->id}", "/assets/{$radio->id}/handover", ['employee_number' => $number]);
    $handover = Handover::query()->outstanding()->sole();
    F::ok($this, "/assets/{$radio->id}", "/assets/{$radio->id}/handovers/{$handover->id}/return", ['outcome' => 'damaged', 'incident_report' => 'Antena patah', 'incident' => $pdf()]);
    F::ok($this, "/assets/{$radio->id}", "/assets/{$radio->id}/repaired", ['reason' => 'Diperbaiki']);
    F::ok($this, "/assets/{$radio->id}", "/assets/{$radio->id}/retire", ['reason' => 'Usang']);
    expect([$radio->fresh()->status, $shirt->fresh()->stock])->toBe(['retired', 3]);

    $hr = OrgFixtures::user(['TRN.view', 'TRN.manage', 'TRN.download'])->fresh();
    $this->actingAs($hr);
    F::ok($this, '/training/courses', '/training/courses', ['code' => 'K3', 'name' => 'K3 dasar', 'provider' => 'Contoh', 'valid_months' => '12']);
    $course = Course::query()->sole();
    F::ok($this, '/training/courses', "/training/courses/{$course->id}", ['name' => 'K3 umum']);
    F::ok($this, '/training', '/training/sessions', ['course_id' => (string) $course->id, 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-02', 'location' => 'Aula']);
    $session = Session::query()->sole();
    F::ok($this, "/training/sessions/{$session->id}", "/training/sessions/{$session->id}/participants", ['employee_numbers' => $number]);
    $participant = $session->participants()->sole();
    F::ok($this, "/training/sessions/{$session->id}", "/training/sessions/{$session->id}/participants/{$participant->id}", ['status' => 'completed', 'completed_on' => '2026-11-02', 'score' => '88', 'evidence' => $pdf('n')]);
    F::ok($this, '/training/certificates', '/training/certificates', ['employee_number' => $number, 'course_id' => (string) $course->id, 'number' => 'K3-1', 'issued_on' => '2026-11-02', 'file' => $pdf('s')]);
    expect($participant->fresh()->status)->toBe('completed');

    $project = $worker['placement']->project_id;
    $pic = C::pic([['project', $project]]);
    $this->actingAs($pic);
    F::ok($this, '/client', '/client/feedback', ['rating' => '5', 'message' => 'Baik']);
    $ops = OrgFixtures::user(['CPT.view', 'CPT.review'])->fresh();
    $this->actingAs($ops);
    $feedback = Feedback::query()->sole();
    F::ok($this, '/client-feedback', "/client-feedback/{$feedback->id}", ['response' => 'Terima kasih']);
});

it('submits every offboarding form', function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    O::boot();
    $first = A::worker();
    $hr = O::hr();
    $manager = O::manager();
    $payroll = O::payroll();
    $submit = function ($worker, string $date) use ($hr) {
        $worker['employee']->update(['join_date' => '2026-01-01']);
        $this->actingAs($hr);
        F::ok($this, '/offboarding', '/offboarding', ['employee_number' => $worker['employee']->employee_number, 'type' => 'resign', 'effective_date' => $date, 'reason' => 'Pindah']);

        return OffboardingCase::query()->latest('id')->firstOrFail();
    };
    $decide = function (OffboardingCase $case, string $decision, ?string $reason = null) use ($manager) {
        $this->actingAs($manager);
        F::ok($this, "/offboarding/{$case->id}", "/offboarding/{$case->id}/decide", ['decision' => $decision] + ($reason ? ['reason' => $reason] : []));
    };
    $step = function ($actor, OffboardingCase $case, string $name, array $fill = [], array $match = []) {
        $this->actingAs($actor);
        F::ok($this, "/offboarding/{$case->id}", "/offboarding/{$case->id}/{$name}", $fill, $match);
    };

    $case = $submit($first, '2026-11-09');
    $decide($case, 'return', 'Periksa tanggal');
    $this->actingAs($hr);
    F::ok($this, "/offboarding/{$case->id}", "/offboarding/{$case->id}/resubmit", ['effective_date' => '2026-11-09', 'reason' => 'Sudah benar']);
    $decide($case, 'approve');
    $step($hr, $case, 'refresh');
    $manual = $case->items()->where('kind', 'manual')->where('status', 'pending')->orderBy('id')->get();
    $step($hr, $case, 'item', [], ['item_id' => $manual[0]->id]);
    $step($manager, $case, 'waive', ['note' => 'Tidak berlaku'], ['item_id' => $manual[1]->id]);
    $step($hr, $case, 'send', ['note' => 'Sisa kewajiban']);
    $step($payroll, $case, 'review', ['reference' => 'P-11']);
    $step($hr, $case, 'complete');
    $step($hr, $case, 'archive');
});

it('submits the future offboarding cancel and revoke forms', function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    O::boot();
    $worker = A::worker();
    $worker['employee']->update(['join_date' => '2026-01-01']);
    $hr = O::hr();
    $boss = OrgFixtures::user(['OFF.view', 'OFF.update', 'OFF.review', 'OFF.approve'])->fresh();

    $this->actingAs($hr);
    F::ok($this, '/offboarding', '/offboarding', ['employee_number' => $worker['employee']->employee_number, 'type' => 'resign', 'effective_date' => '2026-11-12', 'reason' => 'Pindah']);
    $case = OffboardingCase::query()->sole();
    $this->actingAs($boss);
    F::ok($this, "/offboarding/{$case->id}", "/offboarding/{$case->id}/decide", ['decision' => 'approve']);
    Carbon::setTestNow('2026-11-13 02:00:00');
    F::ok($this, "/offboarding/{$case->id}", "/offboarding/{$case->id}/revoke");
    expect($case->fresh()->access_revoked_at)->not->toBeNull();

    $second = A::worker(AssignmentFixtures::slot());
    $second['employee']->update(['join_date' => '2026-01-01']);
    $this->actingAs($hr);
    F::ok($this, '/offboarding', '/offboarding', ['employee_number' => $second['employee']->employee_number, 'type' => 'resign', 'effective_date' => '2026-11-30', 'reason' => 'Pindah']);
    $next = OffboardingCase::query()->latest('id')->first();
    F::ok($this, "/offboarding/{$next->id}", "/offboarding/{$next->id}/cancel", ['note' => 'Tidak jadi']);
    expect($next->fresh()->getAttribute('status'))->toBe('cancelled');
});

it('submits every billing form', function () {
    Carbon::setTestNow('2026-11-01 02:00:00');
    B::boot();
    $worker = A::worker();
    $project = (string) $worker['placement']->project_id;
    $finance = B::finance();
    Carbon::setTestNow('2026-12-02 02:00:00');
    $reviewer = B::reviewer();
    $approver = B::approver();
    $make = function (string $month) use ($finance, $project) {
        $this->actingAs($finance);
        F::ok($this, '/billing', '/billing', ['project_id' => $project, 'month' => $month]);

        return Invoice::query()->latest('id')->firstOrFail();
    };
    $on = function ($actor, Invoice $invoice, string $path, array $fill = [], array $match = []) {
        $this->actingAs($actor);
        F::ok($this, "/billing/{$invoice->id}", "/billing/{$invoice->id}/{$path}", $fill, $match);
    };

    $this->actingAs($finance);
    F::ok($this, '/billing/rates', '/billing/rates', ['project_id' => $project, 'unit' => 'person_month', 'rate' => '6000000', 'effective_from' => '2026-01-01']);
    $invoice = $make('2026-11');
    $on($finance, $invoice, 'lines/calculate');
    $on($finance, $invoice, 'lines/add', ['description' => 'Tambahan', 'quantity' => '1', 'rate' => '1000', 'reason' => 'Contoh']);
    $line = $invoice->lines()->where('source', 'adjustment')->sole();
    $on($finance, $invoice, 'lines/remove', [], ['line_id' => $line->id]);
    $on($reviewer, $invoice, 'review');
    $on($finance, $invoice, 'submit');
    $on($approver, $invoice, 'decide', ['decision' => 'return', 'reason' => 'Cek lagi']);
    $on($finance, $invoice, 'lines/calculate');
    $on($reviewer, $invoice, 'review');
    $on($finance, $invoice, 'submit');
    $on($approver, $invoice, 'decide', ['decision' => 'approve']);
    $on($finance, $invoice, 'issue');

    // Penyesuaian dari invoice terbit, lalu dibatalkan; invoice asal dibayar.
    $this->actingAs($finance);
    F::ok($this, "/billing/{$invoice->id}", '/billing', ['note' => 'Sengketa'], ['source_id' => $invoice->id]);
    $credit = Invoice::query()->latest('id')->firstOrFail();
    $on($approver, $credit, 'void', ['reason' => 'Tidak jadi']);
    $on($finance, $invoice, 'paid', ['reference' => 'TRF']);

    // Baris manual untuk yang pindah di tengah bulan.
    $worker['placement']->forceFill(['end_date' => '2026-12-15'])->save();
    $moved = $worker['placement']->replicate();
    $moved->forceFill(['site_id' => tap($worker['placement']->site->replicate(), fn ($s) => $s->forceFill(['code' => 'S-PINDAH'])->save())->id, 'start_date' => '2026-12-16', 'end_date' => '2026-12-31'])->save();
    Carbon::setTestNow('2027-01-02 02:00:00');
    $december = $make('2026-12');
    $on($finance, $december, 'lines/calculate');
    $on($finance, $december, 'lines/add', ['description' => 'Setengah bulan', 'quantity' => '1', 'rate' => '3000000', 'reason' => 'Pindah']);
    $on($finance, $december, 'lines/confirm', ['reason' => 'Dihitung manual']);

    expect([$invoice->fresh()->getAttribute('status'), $credit->fresh()->getAttribute('status'), $december->fresh()->getAttribute('status')])->toBe(['paid', 'void', 'calculated']);
});
