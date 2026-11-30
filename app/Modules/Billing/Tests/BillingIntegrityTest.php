<?php

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Site\Models\Site;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\BillingFixtures as B;

/*
| Regresi temuan review modul BIL (2026-11-30): karyawan pindah di tengah bulan (B1), persetujuan sendiri (B2, B3), bulan belum
| berakhir (B4), pembatalan invoice berpenyesuaian (B5), dan persetujuan tanpa izin lihat (B6). Tarif hanya contoh.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-01 02:00:00');
    B::boot();
    $this->w = A::worker();
    $this->project = $this->w['placement']->project_id;
    $this->finance = B::finance();
    B::rate($this->finance, $this->project, 6000000);
    Carbon::setTestNow('2026-12-02 02:00:00');
    $this->edit = fn ($actor, $invoice, string $step, array $data = []) => app(EditInvoice::class)->handle($actor, $invoice->fresh(), $step, $data, 'e-'.uniqid())->fresh();
    $this->line = fn ($actor, $invoice, string $rate = '3000000', int $qty = 1) => ($this->edit)($actor, $invoice, 'add', ['description' => 'Koreksi', 'quantity' => (string) $qty, 'rate' => $rate, 'reason' => 'Contoh']);
    $this->ready = function ($invoice, $submitter) {
        B::step(B::reviewer(), $invoice, 'review');
        B::step($submitter, $invoice, 'submit');
    };
    /* Pindahkan penempatan pada tanggal 16 ke site lain, di proyek yang sama atau proyek lain. */
    $this->move = function (Assignment $first, ?int $projectId = null) {
        $site = tap($first->site->replicate(), fn (Site $s) => $s->forceFill(['code' => 'S-'.uniqid(), 'name' => 'Site pindahan'])->save());
        $first->forceFill(['end_date' => '2026-11-15'])->save();
        $second = $first->replicate();
        $second->forceFill(['project_id' => $projectId ?? $first->project_id, 'site_id' => $site->id, 'start_date' => '2026-11-16', 'previous_assignment_id' => $first->id, 'end_date' => '2026-12-31'])->save();
    };
});

afterEach(fn () => Carbon::setTestNow());

it('B1: never bills a person who moved twice, and requires a manual line plus confirmation', function () {
    ($this->move)($this->w['placement']);
    $invoice = B::invoice($this->finance, $this->project);

    expect($invoice->getAttribute('status'))->toBe('draft')->and($invoice->total)->toBe(0)->and($invoice->manual_items)->toBe([$this->w['employee']->employee_number])
        ->and(fn () => ($this->edit)($this->finance, $invoice, 'confirm', ['reason' => 'x']))->toThrow(ValidationException::class);
    $invoice = ($this->line)($this->finance, $invoice);
    expect($invoice->getAttribute('status'))->toBe('draft')->and(fn () => ($this->edit)($this->finance, $invoice, 'confirm', ['reason' => '']))->toThrow(ValidationException::class);
    $invoice = ($this->edit)($this->finance, $invoice, 'confirm', ['reason' => 'Setengah bulan di tiap site']);

    expect($invoice->getAttribute('status'))->toBe('calculated')->and($invoice->total)->toBe(3000000)->and($invoice->awaitsManualEntry())->toBeFalse()->and($invoice->manual_note)->toBe('Setengah bulan di tiap site');
});

it('B1: also holds back someone who moved to another project, while billing the others', function () {
    $stays = A::worker(AssignmentFixtures::slot());
    Assignment::query()->whereKey($stays['placement']->id)->update(['project_id' => $this->project, 'start_date' => '2026-11-01', 'end_date' => '2026-12-31']);
    ($this->move)($this->w['placement'], AssignmentFixtures::slot()['project']->id);
    $invoice = B::invoice($this->finance, $this->project);

    expect($invoice->total)->toBe(6000000)->and($invoice->manual_items)->toBe([$this->w['employee']->employee_number])->and($invoice->getAttribute('status'))->toBe('draft');
});

it('B4: bills a month only after it has ended, also with manual lines', function () {
    Carbon::setTestNow('2026-11-20 02:00:00');
    $invoice = B::invoice($this->finance, $this->project);
    expect($invoice->getAttribute('status'))->toBe('draft')->and($invoice->lines)->toHaveCount(0)->and($invoice->issues)->toContain(__('bil::bil.issue.period_open'));
    expect(($this->line)($this->finance, $invoice)->getAttribute('status'))->toBe('draft');

    $manual = app(CreateInvoice::class)->handle($this->finance, ['project_id' => $this->project, 'month' => '2027-01'], 'jan');
    expect(($this->line)($this->finance, $manual)->getAttribute('status'))->toBe('draft');
});

it('B2 and B3: keeps review and approval away from everyone who shaped the invoice', function () {
    $author = B::user(['BIL.view', 'BIL.manage', 'BIL.review', 'BIL.approve']);
    $creator = B::user(['BIL.view', 'BIL.manage', 'BIL.review', 'BIL.approve']);
    $invoice = app(CreateInvoice::class)->handle($creator, ['project_id' => $this->project, 'month' => '2026-11'], 'c1');
    $invoice = ($this->line)($author, $invoice);
    $invoice = ($this->edit)($author, $invoice, 'remove', ['line_id' => $invoice->lines()->sole()->id]); // baris dicabut tetap dihitung sebagai ikut mengubah
    $invoice = ($this->edit)($this->finance, $invoice, 'calculate');

    expect(fn () => B::step($author, $invoice, 'review'))->toThrow(AuthorizationException::class)->and(fn () => B::step($creator, $invoice, 'review'))->toThrow(AuthorizationException::class);
    ($this->ready)($invoice, $this->finance);

    foreach ([$author, $creator] as $user) {
        expect(fn () => B::decide($invoice, $user))->toThrow(ValidationException::class);
    }

    expect($invoice->fresh()->getAttribute('status'))->toBe('in_review');
    B::decide($invoice);
    expect($invoice->fresh()->getAttribute('status'))->toBe('approved');
});

it('B6: requires the right to see the invoice in order to approve it', function () {
    $invoice = B::invoice($this->finance, $this->project);
    ($this->ready)($invoice, $this->finance);

    expect(fn () => B::decide($invoice, B::user(['BIL.approve'])))->toThrow(ValidationException::class)->and($invoice->fresh()->getAttribute('status'))->toBe('in_review');
});

it('B5: voids adjustments before their source and never issues a credit against a voided invoice', function () {
    $source = B::invoice($this->finance, $this->project);
    ($this->ready)($source, $this->finance);
    B::decide($source);
    B::step($this->finance, $source, 'issue');
    $credit = app(CreateInvoice::class)->handle($this->finance, ['source_id' => $source->id, 'note' => 'Sengketa'], 'a1');
    ($this->line)($this->finance, $credit, '100', -1);

    expect(fn () => B::step(B::approver(), $source, 'void', ['reason' => 'Salah']))->toThrow(ValidationException::class);
    B::step(B::approver(), $credit, 'void', ['reason' => 'Batal']);
    B::step(B::approver(), $source, 'void', ['reason' => 'Salah']);
    expect($source->fresh()->getAttribute('status'))->toBe('void')
        ->and(fn () => app(CreateInvoice::class)->handle($this->finance, ['source_id' => $source->id, 'note' => 'x'], 'a2'))->toThrow(ValidationException::class);
});
