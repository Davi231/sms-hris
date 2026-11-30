<?php

use App\Modules\Audit\AuditDomains;
use App\Modules\Audit\Models\AuditDomain;
use App\Support\Audit\AuditEvents;
use App\Support\Audit\AuditLogger;

/*
| AUD-001: registri event (semua aksi yang dicatat kode harus terdaftar), kolom module dan correlation_id,
| serta domain audit untuk scope akses.
*/

it('registers every audit action written anywhere in the code', function () {
    $actions = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (preg_match('/\.php$/', $file) && ! str_contains($file, '/Tests/')) {
            preg_match_all('/->record\(\s*\'([a-z_]+(?:\.[a-z_]+)+)\'/', file_get_contents($file), $m);
            array_push($actions, ...$m[1]);
        }
    }

    expect(array_values(array_diff(array_unique($actions), AuditEvents::actions())))->toBe([]);
});

it('derives the domain from the action and flags security events', function () {
    expect(AuditEvents::domain('rbac.role.created'))->toBe('rbac')
        ->and(AuditEvents::isSecurity('auth.login.failed'))->toBeTrue()
        ->and(AuditEvents::isSecurity('access.denied'))->toBeTrue()
        ->and(AuditEvents::isSecurity('rbac.role.created'))->toBeFalse();
});

it('syncs one audit domain per registered domain, idempotently', function () {
    app(AuditDomains::class)->sync();
    app(AuditDomains::class)->sync();

    expect(AuditDomain::count())->toBe(count(AuditEvents::domains()))->and(AuditDomain::where('key', 'approval')->exists())->toBeTrue();
});

it('stores module and a correlation id shared by every event of one request', function () {
    $logger = app(AuditLogger::class);

    $a = $logger->record('rbac.role.created');
    $b = $logger->record('rbac.role.revoked');

    expect($a->module)->toBe('rbac')->and($a->correlation_id)->not->toBeNull()->and($b->correlation_id)->toBe($a->correlation_id);
});

it('sends the correlation id back as X-Request-Id', function () {
    $response = $this->get(route('login'));

    expect($response->headers->get('X-Request-Id'))->toMatch('/^[0-9a-f-]{36}$/');
});
