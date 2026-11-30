<?php

use App\Models\User;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditImmutableException;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/*
| AUD (irisan minimal): log append-only, rahasia disamarkan, kegagalan audit pada
| aksi kritis memblokir commit (CLAUDE.md aturan 11).
*/

it('records an event with actor, object, scope and version', function () {
    $actor = User::factory()->create();
    $object = User::factory()->create();

    $log = app(AuditLogger::class)->record('rbac.role.assign', actor: $actor, object: $object, critical: true,
        scope: ['site' => 9], version: 3, metadata: ['reason' => 'tugas baru']);

    expect($log)->toBeInstanceOf(AuditLog::class)
        ->and($log->actor_id)->toBe($actor->id)
        ->and($log->object_type)->toBe(User::class)
        ->and($log->object_id)->toBe((string) $object->id)
        ->and($log->result)->toBe('success')
        ->and($log->critical)->toBeTrue()
        ->and($log->scope)->toBe(['site' => 9])
        ->and($log->object_version)->toBe(3)
        ->and($log->occurred_at)->not->toBeNull();
});

it('redacts secrets, tokens, passwords and OTP values recursively', function () {
    $log = app(AuditLogger::class)->record('auth.login', metadata: [
        'email' => 'a@b.test',
        'password' => 'rahasia',
        'nested' => ['token' => 'abc', 'otp_code' => '123456', 'recovery_codes' => ['x'], 'Authorization' => 'Bearer z'],
    ]);

    expect($log->metadata)->toBe([
        'email' => 'a@b.test',
        'password' => '[redacted]',
        'nested' => ['token' => '[redacted]', 'otp_code' => '[redacted]', 'recovery_codes' => '[redacted]', 'Authorization' => '[redacted]'],
    ]);
    expect(json_encode(AuditLog::query()->first()->getAttributes()))->not->toContain('rahasia')->not->toContain('123456');
});

it('is append-only: update and delete are refused', function () {
    $log = app(AuditLogger::class)->record('x.y');

    expect(fn () => $log->update(['action' => 'z']))->toThrow(AuditImmutableException::class);
    expect(fn () => $log->delete())->toThrow(AuditImmutableException::class);
    expect(fn () => AuditLog::query()->update(['action' => 'z']))->toThrow(AuditImmutableException::class);
    expect(AuditLog::count())->toBe(1)->and(AuditLog::first()->action)->toBe('x.y');
});

it('blocks the commit when a critical audit write fails', function () {
    $broken = ['bytes' => "\xB1\x31"]; // JSON tidak valid -> penulisan audit gagal

    expect(fn () => DB::transaction(function () use ($broken) {
        User::factory()->create(['email' => 'tidak-boleh-tersimpan@example.test']);
        app(AuditLogger::class)->record('rbac.role.assign', critical: true, metadata: $broken);
    }))->toThrow(AuditFailedException::class);

    expect(User::where('email', 'tidak-boleh-tersimpan@example.test')->exists())->toBeFalse();
});

it('does not break a non-critical flow when the audit write fails', function () {
    $result = app(AuditLogger::class)->record('auth.login.failed', critical: false, metadata: ['bytes' => "\xB1\x31"]);

    expect($result)->toBeNull();
});
