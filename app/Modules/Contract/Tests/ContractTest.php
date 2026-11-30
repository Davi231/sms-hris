<?php

use App\Models\User;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\ContractReminders;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures;
use Tests\Support\EmployeeFixtures;
use Tests\Support\HiringFixtures as H;
use Tests\Support\Rbac;

/* CTR: generate dari template sah, variabel kosong memblokir, nomor unik, final immutable, signed dari bukti, milik karyawan, pengingat. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $this->employee = EmployeeFixtures::active(null, ['full_name' => 'Rina Kontrak']);
});

afterEach(fn () => Carbon::setTestNow());

it('blocks submission while a variable is empty', function () {
    $contract = H::generate($this->employee, data: ['salary' => '']);

    expect($contract->body)->toContain('{{salary.amount}}')->and(fn () => app(SubmitContract::class)->handle(H::hr(), $contract, 's1'))->toThrow(ValidationException::class);
});

it('numbers uniquely, freezes the final text, and keeps old contracts unchanged', function () {
    $first = H::approved($this->employee);
    $second = H::approved(EmployeeFixtures::active(), ['salary' => '7000000']);

    expect($first->number)->not->toBe($second->number)->and($first->body)->toContain('Rina Kontrak')->toContain('Rp 5.000.000')->toContain($first->number)
        ->and(fn () => $first->update(['body' => 'diubah']))->toThrow(RecordLockedException::class)
        ->and(fn () => $first->fresh()->delete())->toThrow(RecordLockedException::class);
});

it('is signed only with evidence, then visible and downloadable to its owner', function () {
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('ctr-emp', ['PORTAL.employee', 'CTR.view', 'CTR.download']), [['own']]);
    $this->employee->update(['user_id' => $user->id]);
    $contract = H::approved($this->employee);

    $this->actingAs($user)->get("/employee/contracts/{$contract->id}")->assertNotFound(); // belum dikirim
    H::step($contract, 'send');
    expect(fn () => H::step($contract, 'sign', ['signed_on' => '2026-11-02']))->toThrow(ValidationException::class)->and($contract->fresh()->displayStatus())->toBe('sent');
    H::step($contract, 'sign', ['signed_on' => '2026-11-02', 'evidence' => AttendanceFixtures::selfie()]);

    expect($contract->fresh()->displayStatus())->toBe('active');
    $this->actingAs($user)->get('/employee/contracts')->assertOk()->assertSee($contract->number);
    $this->get("/employee/contracts/{$contract->id}")->assertOk()->assertSee('Rina Kontrak');
    $pdf = $this->get("/employee/contracts/{$contract->id}/download/pdf")->assertOk()->getContent();
    expect($pdf)->toStartWith('%PDF')->and($this->get("/employee/contracts/{$contract->id}/download/docx")->assertOk()->getContent())->toStartWith('PK')
        ->and(app(ContractReminders::class)->run())->toBe(1)->and(app(ContractReminders::class)->run())->toBe(0);
});

it('hides salary contracts from managers without the salary field', function () {
    $contract = H::approved($this->employee);

    expect(fn () => H::generate($this->employee, actor: H::hr(false)))->toThrow(ValidationException::class);
    $this->actingAs(H::hr(false))->get("/contracts/{$contract->id}")->assertOk()->assertDontSee('Rp 5.000.000')->assertSee(__('ctr::ctr.ui.hidden_body'));
    $this->get("/contracts/{$contract->id}/download/pdf")->assertForbidden();
    $this->actingAs(H::hr())->get("/contracts/{$contract->id}")->assertOk()->assertSee('Rp 5.000.000');
    $this->get('/contracts')->assertOk();
    $this->get('/contracts/templates')->assertOk();
    $this->get('/contracts/generate')->assertOk();
});
