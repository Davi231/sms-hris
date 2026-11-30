<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Modules\Config\ParameterValidator;
use Illuminate\Support\Carbon;

/*
| Pembaca parameter: hanya versi APPROVED yang berlaku; draf dan validated tidak pernah terbaca.
| Definisi bertipe: tipe diturunkan dari nilai bawaan, rentang eksplisit, modul dapat mendaftarkan parameternya.
*/

it('reads only approved versions', function () {
    foreach (['draft' => 11, 'validated' => 12, 'approved' => 13] as $status => $value) {
        SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => $value, 'effective_from' => '2020-01-01', 'version' => $value, 'status' => $status]);
    }

    expect(app(Parameters::class)->get('auth.login.max_attempts'))->toBe(13);
    SystemParameter::where('status', 'approved')->delete();
    expect(app(Parameters::class)->get('auth.login.max_attempts'))->toBe(5);
});

it('prefers the latest effective date, then the highest version, and honours an explicit end date', function () {
    SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 3, 'effective_from' => '2026-01-01', 'effective_to' => '2026-03-31', 'version' => 1, 'status' => 'approved']);
    SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 8, 'effective_from' => '2026-06-01', 'version' => 2, 'status' => 'approved']);

    $p = app(Parameters::class);

    expect($p->get('auth.login.max_attempts', Carbon::parse('2026-02-01')))->toBe(3)
        ->and($p->get('auth.login.max_attempts', Carbon::parse('2026-04-15')))->toBe(5) // celah: kembali ke nilai bawaan
        ->and($p->get('auth.login.max_attempts', Carbon::parse('2026-07-01')))->toBe(8)
        ->and($p->versionOn('auth.login.max_attempts', Carbon::parse('2026-07-01'))->version)->toBe(2)
        ->and($p->versionOn('auth.login.max_attempts', Carbon::parse('2025-01-01')))->toBeNull();
});

it('gives every definition a normalized type, bounds and critical flag', function () {
    $definitions = app(Parameters::class)->definitions();

    foreach ($definitions as $key => $d) {
        expect($d)->toHaveKeys(['key', 'default', 'dec', 'type', 'critical', 'group'])->and($d['key'])->toBe($key)->and(in_array($d['type'], ParameterValidator::TYPES, true))->toBeTrue();
    }

    expect($definitions['auth.login.max_attempts'])->toMatchArray(['type' => 'int', 'min' => 1, 'max' => 50, 'critical' => true, 'group' => 'auth'])
        ->and($definitions['ntf.email_enabled']['type'])->toBe('bool')
        ->and($definitions['ntf.retry.backoff_minutes']['type'])->toBe('int_list')
        ->and($definitions['aud.retention_months']['type'])->toBe('int_nullable');
});

it('lets modules register their own definitions but refuses duplicates and untyped nulls', function () {
    $p = app(Parameters::class);
    $p->register(['demo.limit' => ['value' => 10, 'dec' => 'DEC-08', 'note' => 'x', 'min' => 1, 'max' => 20]]);

    expect($p->get('demo.limit'))->toBe(10)->and($p->definition('demo.limit')['type'])->toBe('int');
    expect(fn () => $p->register(['demo.limit' => ['value' => 1, 'dec' => 'DEC-08', 'note' => 'x']]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $p->register(['demo.nulls' => ['value' => null, 'dec' => 'DEC-08', 'note' => 'x']]))->toThrow(InvalidArgumentException::class);
});

it('casts and validates by type', function () {
    $v = new ParameterValidator;
    $int = ['type' => 'int', 'min' => 1, 'max' => 5];

    expect($v->cast($int, '3'))->toBe(3)
        ->and($v->cast(['type' => 'bool'], 'true'))->toBeTrue()
        ->and($v->cast(['type' => 'bool'], '0'))->toBeFalse()
        ->and($v->cast(['type' => 'int_list'], '1, 5,15'))->toBe([1, 5, 15])
        ->and($v->cast(['type' => 'int_list'], '[2,4]'))->toBe([2, 4])
        ->and($v->cast(['type' => 'int_nullable'], ''))->toBeNull()
        ->and($v->cast(['type' => 'int_nullable'], '12'))->toBe(12)
        ->and($v->cast(['type' => 'string'], ' abc '))->toBe('abc');
    expect(fn () => $v->cast($int, '3.5'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $v->cast(['type' => 'bool'], 'ya-mungkin'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $v->cast(['type' => 'int_list'], '1,a'))->toThrow(InvalidArgumentException::class);
    expect($v->errors($int, 0))->not->toBe([])->and($v->errors($int, 6))->not->toBe([])->and($v->errors($int, 5))->toBe([])
        ->and($v->errors(['type' => 'int_list', 'min' => 1, 'max' => 10], [1, 11]))->not->toBe([])
        ->and($v->errors(['type' => 'string', 'max' => 3], 'abcd'))->not->toBe([])
        ->and($v->errors(['type' => 'string', 'allowed' => ['a', 'b']], 'c'))->not->toBe([]);
});
