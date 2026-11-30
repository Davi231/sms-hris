<?php

use App\Modules\Asset\Actions\HandOverAsset;
use App\Modules\Asset\Actions\ReturnAsset;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Offboarding\Actions\ProgressOffboarding;
use App\Support\Approval\SelfApprovalException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OffboardingFixtures as O;
use Tests\Support\OrgFixtures;
use Tests\Support\Rbac;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    O::boot();
    $this->w = A::worker();
    $this->hr = O::hr();
    $this->step = fn ($actor, $case, string $step, array $data = []) => app(ProgressOffboarding::class)->handle($actor, $case->fresh(), $step, $data, (string) Str::uuid());
});

afterEach(fn () => Carbon::setTestNow());

it('revokes access only after the last working day and keeps history (UAT-OFF)', function () {
    $case = O::submit($this->hr, $this->w['employee'], '2026-11-12');
    expect(fn () => O::submit($this->hr, $this->w['employee'], '2026-11-20'))->toThrow(ValidationException::class)
        ->and(fn () => O::approve($case, $this->hr))->toThrow(SelfApprovalException::class);
    $case = O::approve($case);

    expect($case->getAttribute('status'))->toBe('clearance')->and($case->access_revoked_at)->toBeNull()->and($this->w['user']->fresh()->isActive())->toBeTrue()
        ->and(fn () => ($this->step)($this->hr, $case, 'revoke'))->toThrow(ValidationException::class);

    Carbon::setTestNow('2026-11-13 02:00:00');
    Artisan::call('off:apply');

    expect($this->w['user']->fresh()->isActive())->toBeFalse()->and($this->w['employee']->fresh()->status)->toBe('inactive')
        ->and(Assignment::query()->find($this->w['placement']->id)->end_date->toDateString())->toBe('2026-11-12')
        ->and($case->fresh()->access_revoked_at)->not->toBeNull()
        ->and(Assignment::query()->count())->toBe(1);
});

it('blocks completion until assets are back, the checklist is done, and payroll reviewed by someone else', function () {
    $this->w['employee']->update(['join_date' => '2026-01-01']);
    $asset = O::asset();
    $ga = OrgFixtures::user(['AST.view', 'AST.manage'])->fresh();
    $handover = app(HandOverAsset::class)->handle($ga, $asset, ['employee_number' => $this->w['employee']->employee_number], 'h1');
    $case = O::approve(O::submit($this->hr, $this->w['employee'], '2026-11-09')); // tanggal lewat: langsung berlaku

    expect($case->access_revoked_at)->not->toBeNull()->and($case->items()->where('kind', 'asset')->sole()->status)->toBe('pending');
    ($this->step)($this->hr, $case, 'send', ['note' => 'Sisa cuti dan gaji berjalan']);
    $both = O::hr();
    Rbac::grant($both, Rbac::role('off-settle', ['OFF.settle']), [['company']]);
    expect(fn () => ($this->step)($this->hr, $case, 'review', ['reference' => 'P-11']))->toThrow(AuthorizationException::class);
    ($this->step)(O::payroll(), $case, 'review', ['reference' => 'P-11']);
    expect(fn () => ($this->step)($this->hr, $case, 'complete'))->toThrow(ValidationException::class);

    app(ReturnAsset::class)->handle($ga, $handover->fresh(), ['outcome' => 'returned'], 'r1');
    ($this->step)($this->hr, $case, 'refresh');

    foreach ($case->items()->where('status', 'pending')->where('kind', 'manual')->get() as $item) {
        ($this->step)($this->hr, $case, 'item', ['item_id' => $item->id]);
    }

    ($this->step)($this->hr, $case, 'complete');
    ($this->step)($this->hr, $case, 'archive');
    expect($case->fresh()->getAttribute('status'))->toBe('archived')->and(fn () => ($this->step)($this->hr, $case, 'cancel', ['note' => 'x']))->toThrow(ValidationException::class);
});

it('serves the management pages and the employee view', function () {
    $this->actingAs($this->hr)->post('/offboarding', ['employee_number' => $this->w['employee']->employee_number, 'type' => 'resign', 'effective_date' => '2026-11-30', 'reason' => 'Pindah kota', 'key' => 'h1'])->assertRedirect('/offboarding');
    $this->get('/offboarding')->assertOk()->assertSee('OFF-00001');
    $manager = O::manager();
    $this->actingAs($manager)->get('/offboarding/1')->assertOk()->assertSee(__('off::off.ui.approve'));
    $this->post('/offboarding/1/decide', ['decision' => 'approve', 'key' => 'h2'])->assertRedirect();
    $this->get('/offboarding/1')->assertOk()->assertSee(__('off::off.ui.checklist'));
    Rbac::grant($this->w['user'], Rbac::role('off-me', ['OFF.view']), [['own']]);
    $this->actingAs($this->w['user']->fresh())->get('/employee/offboarding')->assertOk()->assertSee(__('off::off.ui.access_notice'));
});
