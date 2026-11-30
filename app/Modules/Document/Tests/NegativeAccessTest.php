<?php

use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Models\Document;
use Illuminate\Support\Facades\URL;
use Tests\Support\DocumentFixtures as F;
use Tests\Support\NegativeAccess;

/*
| Akses negatif DOC (template NegativeAccess):
|  ROLE : tanpa DOC.view/create/update/archive/download ditolak (403), termasuk unduh dengan tautan bertanda tangan yang sah;
|  SCOPE: dokumen di luar scope atau milik orang lain = 404 (detail, versi baru, arsip, tautan akses, berkas);
|  URL  : URL/POST/unduh langsung tanpa sesi diarahkan ke login; tidak ada perubahan data.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    $hr = F::user(['DOC.create']);
    $version = app(UploadDocument::class)->handle($hr, F::pdf('rahasia.pdf'), ['category' => 'identity', 'owner_user_id' => $hr->id, 'site_id' => 9], 'neg-1')->fresh();
    $document = $version->document;
    $nobody = F::user([]);
    $viewer = F::user(['DOC.view'], [['site', 9]]);
    $otherSite = F::user(['DOC.view', 'DOC.download', 'DOC.update', 'DOC.archive'], [['site', 4]]);
    $signedFor = fn ($user) => URL::temporarySignedRoute('documents.file', now()->addMinutes(5), ['version' => $version->public_id, 'mode' => 'download', 'u' => $user->id]);
    $unchanged = fn () => expect($document->fresh()->status)->toBe('active')->and($document->versions()->count())->toBe(1)->and(Document::count())->toBe(1);
    $file = fn () => ['file' => F::pdf('baru.pdf'), 'key' => 'n'.uniqid()];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/documents', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/documents/{$document->public_id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/documents', fn () => $viewer, 403, ['category' => 'identity', 'file' => F::pdf(), 'key' => 'n1'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/documents/{$document->public_id}/versions", fn () => $viewer, 403, $file(), $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/documents/{$document->public_id}/archive", fn () => $viewer, 403, ['reason' => 'x', 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/documents/versions/{$version->public_id}/access", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/documents/versions/{$version->public_id}/access", fn () => $viewer, 403), // melihat tidak berarti boleh mengunduh
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', $signedFor($viewer), fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/documents/{$document->public_id}", fn () => $otherSite, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/documents/{$document->public_id}/versions", fn () => $otherSite, 404, $file(), $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/documents/{$document->public_id}/archive", fn () => $otherSite, 404, ['reason' => 'x', 'key' => 'n3'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/documents/versions/{$version->public_id}/access", fn () => $otherSite, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $signedFor($otherSite), fn () => $otherSite, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/documents/01ARZ3NDEKTSV4RRFFQ69G5FAV', fn () => $otherSite, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/documents', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/documents/{$document->public_id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/documents/versions/{$version->public_id}/access", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', $signedFor($hr), null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/documents/{$document->public_id}/archive", null, 302, ['reason' => 'x', 'key' => 'n4'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/documents', null, 302, ['category' => 'identity', 'key' => 'n5']),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('serves no file bytes at any guessable storage path', function () {
    $hr = F::user(['DOC.create']);
    $version = app(UploadDocument::class)->handle($hr, F::pdf(), ['category' => 'identity', 'owner_user_id' => $hr->id], 'neg-2')->fresh();

    foreach (["/storage/{$version->storage_path}", "/storage/documents/{$version->storage_path}", "/documents/{$version->storage_path}"] as $path) {
        // 404, atau 403 dari rute disk lokal bawaan Laravel (tanpa tanda tangan); yang penting tidak ada byte berkas.
        expect($this->actingAs($hr)->get($path)->status())->toBeIn([403, 404]);
    }
});
