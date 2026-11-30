<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use Illuminate\Support\Carbon;

/*
| CFG (irisan minimal): parameter berversi dan bertanggal efektif. Nilai belum
| diputuskan (DEC-08) hidup di sini, bukan di-hardcode di tempat pakai.
*/

it('returns the safe default when no row exists', function () {
    expect(app(Parameters::class)->get('auth.login.max_attempts'))->toBe(5)
        ->and(app(Parameters::class)->get('auth.password.min_length'))->toBe(8)
        ->and(app(Parameters::class)->get('auth.admin_mfa_required'))->toBeFalse();
});

it('uses the effective-dated row and the highest version', function () {
    SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 3, 'effective_from' => '2026-01-01', 'effective_to' => '2026-12-31', 'version' => 1, 'status' => 'approved']);
    SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 4, 'effective_from' => '2026-01-01', 'effective_to' => '2026-12-31', 'version' => 2, 'status' => 'approved']);
    SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 9, 'effective_from' => '2027-01-01', 'version' => 3, 'status' => 'approved']);

    $parameters = app(Parameters::class);

    expect($parameters->get('auth.login.max_attempts', Carbon::parse('2026-06-01')))->toBe(4)
        ->and($parameters->get('auth.login.max_attempts', Carbon::parse('2027-02-01')))->toBe(9)
        ->and($parameters->get('auth.login.max_attempts', Carbon::parse('2025-06-01')))->toBe(5);
});

it('rejects unknown keys so typos cannot silently fall back', function () {
    expect(fn () => app(Parameters::class)->get('auth.login.max_attemps'))->toThrow(InvalidArgumentException::class);
});

it('marks every default as pending a decision', function () {
    foreach (app(Parameters::class)->defaults() as $key => $definition) {
        expect($definition)->toHaveKeys(['value', 'dec'])->and($definition['dec'])->toStartWith('DEC-');
    }
});
