<?php

use App\Models\User;
use App\Modules\Config\Actions\ApplyParameterImport;
use App\Modules\Config\Actions\PreviewParameterImport;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;

/*
| CFG-003: impor dengan preview sebelum penerapan. Semua-atau-tidak-sama-sekali; hasilnya DRAF (tetap lewat validasi dan persetujuan).
*/

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function importer(array $permissions = ['CFG.configure']): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('imp-'.$user->id, $permissions));

    return $user;
}

function importJson(array $rows): string
{
    return json_encode($rows);
}

function goodRows(): array
{
    $from = BusinessDate::now()->addDays(2)->toDateString();

    return [
        ['key' => 'auth.login.max_attempts', 'value' => 6, 'effective_from' => $from, 'reason' => 'penyesuaian'],
        ['key' => 'ntf.retry.backoff_minutes', 'value' => [2, 6, 20], 'effective_from' => $from],
    ];
}

it('previews a JSON file row by row with current and new values and writes nothing', function () {
    $actor = importer();

    $preview = app(PreviewParameterImport::class)->handle($actor, importJson(goodRows()), 'json');

    expect($preview['valid'])->toBeTrue()->and($preview['rows'])->toHaveCount(2)->and($preview['rows'][0])->toMatchArray(['key' => 'auth.login.max_attempts', 'current' => 5, 'value' => 6, 'errors' => []])
        ->and($preview['rows'][1]['value'])->toBe([2, 6, 20])->and($preview['hash'])->toBe(hash('sha256', importJson(goodRows())))
        ->and(SystemParameter::count())->toBe(0);
});

it('previews a CSV file, casting text values by type', function () {
    $from = BusinessDate::now()->addDays(2)->toDateString();
    $csv = "key,value,effective_from,reason\nauth.login.max_attempts,6,{$from},uji\nntf.email_enabled,true,{$from},\nntf.retry.backoff_minutes,\"1,5,10\",{$from},\n";

    $preview = app(PreviewParameterImport::class)->handle(importer(), $csv, 'csv');

    expect($preview['valid'])->toBeTrue()->and(array_column($preview['rows'], 'value'))->toBe([6, true, [1, 5, 10]]);
});

it('flags per-row problems: unknown key, bad type, out of range, past date, duplicate key, open draft', function () {
    $actor = importer();
    app(SaveParameterDraft::class)->handle($actor, 'aud.export_max_rows', 100, BusinessDate::now()->addDay()->toDateString(), null, 'seed');
    $from = BusinessDate::now()->addDays(2)->toDateString();

    $preview = app(PreviewParameterImport::class)->handle($actor, importJson([
        ['key' => 'tidak.ada', 'value' => 1, 'effective_from' => $from],
        ['key' => 'auth.login.max_attempts', 'value' => 'banyak', 'effective_from' => $from],
        ['key' => 'auth.login.lockout_minutes', 'value' => 99999, 'effective_from' => $from],
        ['key' => 'auth.mfa.totp_window', 'value' => 1, 'effective_from' => BusinessDate::now()->subDay()->toDateString()],
        ['key' => 'ntf.retry.max_attempts', 'value' => 4, 'effective_from' => $from],
        ['key' => 'ntf.retry.max_attempts', 'value' => 5, 'effective_from' => $from],
        ['key' => 'aud.export_max_rows', 'value' => 200, 'effective_from' => $from],
    ]), 'json');

    expect($preview['valid'])->toBeFalse();
    $errors = array_map(fn ($r) => $r['errors'] !== [], $preview['rows']);
    expect($errors)->toBe([true, true, true, true, false, true, true]);
});

it('rejects an unreadable, oversized or too long file and a CSV without the required columns', function () {
    $actor = importer();
    $preview = app(PreviewParameterImport::class);

    expect(fn () => $preview->handle($actor, '{bukan json', 'json'))->toThrow(ValidationException::class)
        ->and(fn () => $preview->handle($actor, str_repeat('a', 300000), 'json'))->toThrow(ValidationException::class)
        ->and(fn () => $preview->handle($actor, importJson(array_fill(0, 201, goodRows()[0])), 'json'))->toThrow(ValidationException::class)
        ->and(fn () => $preview->handle($actor, "key,value\nauth.login.max_attempts,6\n", 'csv'))->toThrow(ValidationException::class)
        ->and(fn () => $preview->handle($actor, importJson([]), 'json'))->toThrow(ValidationException::class);
});

it('applies a valid preview as DRAFT versions (no effect yet), once, with a critical audit entry', function () {
    $actor = importer();
    $preview = app(PreviewParameterImport::class)->handle($actor, importJson(goodRows()), 'json');

    $count = app(ApplyParameterImport::class)->handle($actor, $preview['rows'], $preview['hash'], 'imp1');
    $again = app(ApplyParameterImport::class)->handle($actor, $preview['rows'], $preview['hash'], 'imp1');

    expect($count)->toBe(2)->and($again)->toBeNull()->and(SystemParameter::where('status', 'draft')->count())->toBe(2)
        ->and(app(Parameters::class)->get('auth.login.max_attempts', BusinessDate::now()->addMonth()))->toBe(5);
    $entry = AuditLog::where('action', 'config.import.applied')->sole();
    expect($entry->critical)->toBeTrue()->and($entry->metadata['rows'])->toBe(2)->and($entry->metadata['sha256'])->toBe($preview['hash']);
});

it('applies nothing when any row is invalid (all or nothing), even if the client sends the preview back', function () {
    $actor = importer();
    $rows = goodRows();
    $rows[1]['value'] = [2, 6, 99999];
    $preview = app(PreviewParameterImport::class)->handle($actor, importJson($rows), 'json');

    expect(fn () => app(ApplyParameterImport::class)->handle($actor, $preview['rows'], $preview['hash'], 'imp2'))->toThrow(ValidationException::class)
        ->and(SystemParameter::count())->toBe(0);
});

it('re-checks rows at apply time instead of trusting what the client sends', function () {
    $actor = importer();
    $tampered = [['line' => 1, 'key' => 'auth.login.max_attempts', 'value' => 9999, 'effective_from' => BusinessDate::now()->addDay()->toDateString(), 'reason' => null, 'errors' => [], 'current' => 5]];

    expect(fn () => app(ApplyParameterImport::class)->handle($actor, $tampered, 'x', 'imp3'))->toThrow(ValidationException::class)
        ->and(SystemParameter::count())->toBe(0);
});

it('requires CFG.configure to preview and apply', function () {
    $nobody = importer(['CFG.publish', 'CFG.view']);

    expect(fn () => app(PreviewParameterImport::class)->handle($nobody, importJson(goodRows()), 'json'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ApplyParameterImport::class)->handle($nobody, [], 'x', 'imp4'))->toThrow(AuthorizationException::class);
});
