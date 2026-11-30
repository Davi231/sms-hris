<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\DocumentFixtures as F;

/*
| Akses berkas: tanpa tautan publik, tautan bertanda tangan berumur pendek yang terikat pengguna, izin + scope diperiksa ulang,
| akses diaudit sebelum byte dikirim, daftar dibatasi scope, UAT-DOC (tanpa hak gagal meski tahu ID).
*/

beforeEach(fn () => F::boot());

function stored(User $owner, array $meta = [], ?UploadedFile $file = null): DocumentVersion
{
    return app(UploadDocument::class)->handle($owner, $file ?? F::pdf('rahasia.pdf'), $meta + ['category' => 'identity', 'title' => 'KTP', 'owner_user_id' => $owner->id], 'k-'.uniqid())->fresh();
}

function fileUrl(User $for, DocumentVersion $v, string $mode = 'download', int $ttl = 300): string
{
    return URL::temporarySignedRoute('documents.file', now()->addSeconds($ttl), ['version' => $v->public_id, 'mode' => $mode, 'u' => $for->id]);
}

describe('download', function () {
    it('issues a short-lived signed link after the permission check, then streams the file with safe headers and an audit entry', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $version = stored($hr);

        $redirect = $this->actingAs($hr)->get(route('documents.access', $version));
        $redirect->assertRedirect();
        $url = $redirect->headers->get('Location');
        expect($url)->toContain('signature=')->and($url)->toContain('expires=');

        $response = $this->actingAs($hr)->get($url)->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('rahasia.pdf')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Content-Type'))->toContain('application/pdf');
        $entry = AuditLog::where('action', 'document.downloaded')->sole();
        expect($entry->critical)->toBeTrue()->and($entry->actor_id)->toBe($hr->id)->and($entry->metadata['sha256'])->toBe($version->sha256);
    });

    it('fails for a user without DOC.download even if they know the version ID or hold a signed link', function () {
        $hr = F::user(['DOC.create']);
        $version = stored($hr);
        $viewer = F::user(['DOC.view']);

        $this->actingAs($viewer)->get(route('documents.access', $version))->assertForbidden();
        $this->actingAs($viewer)->get(fileUrl($viewer, $version))->assertForbidden(); // tautan yang valid pun tidak cukup
        $this->actingAs(F::user([]))->get(route('documents.access', $version))->assertForbidden();
        expect(AuditLog::where('action', 'document.downloaded')->count())->toBe(0);
    });

    it('answers 404 for a document outside the user scope', function () {
        $hr = F::user(['DOC.create']);
        $version = stored($hr, ['site_id' => 9]);
        $siteFour = F::user(['DOC.view', 'DOC.download'], [['site', 4]]);

        $this->actingAs($siteFour)->get(route('documents.access', $version))->assertNotFound();
        $this->actingAs($siteFour)->get(fileUrl($siteFour, $version))->assertNotFound();
        $this->actingAs(F::user(['DOC.view', 'DOC.download'], [['site', 9]]))->get(route('documents.access', $version))->assertRedirect();
    });

    it('binds the link to its user: someone else cannot use a link issued for another person', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $version = stored($hr);
        $colleague = F::user(['DOC.view', 'DOC.download']);

        $this->actingAs($colleague)->get(fileUrl($hr, $version))->assertForbidden();
        Auth::guard()->forgetUser();
        $this->get(fileUrl($hr, $version))->assertRedirect(route('login')); // tamu diarahkan login
    });

    it('asks for re-authorisation when the link has expired or was tampered with', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $version = stored($hr);
        $url = fileUrl($hr, $version, 'download', 60);

        Carbon::setTestNow(now()->addMinutes(5));
        $this->actingAs($hr)->get($url)->assertForbidden()->assertSee(__('doc::doc.ui.expired_title'))->assertSee(route('documents.access', [$version->public_id, 'mode' => 'download']), false);
        Carbon::setTestNow();

        $this->actingAs($hr)->get(str_replace('mode=download', 'mode=preview', fileUrl($hr, $version)))->assertForbidden();
        $this->actingAs($hr)->get(route('documents.file', ['version' => $version->public_id, 'mode' => 'download', 'u' => $hr->id]))->assertForbidden(); // tanpa tanda tangan
    });

    it('takes the link lifetime from the configuration parameter', function () {
        SystemParameter::create(['key' => 'doc.link_ttl_seconds', 'value' => 60, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $version = stored($hr);

        $url = $this->actingAs($hr)->get(route('documents.access', $version))->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        expect((int) $q['expires'])->toBeLessThanOrEqual(now()->addSeconds(60)->timestamp)->and((int) $q['expires'])->toBeGreaterThan(now()->addSeconds(50)->timestamp);
    });

    it('serves nothing for quarantined or rejected versions', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $rejected = stored($hr, [], F::pdf('x.pdf', '/Launch'));
        $quarantined = stored($hr);
        $quarantined->update(['status' => 'quarantine']);

        foreach ([$rejected, $quarantined] as $v) {
            $this->actingAs($hr)->get(route('documents.access', $v))->assertNotFound();
        }
    });

    it('blocks the download when the audit entry cannot be written', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.download']);
        $version = stored($hr);
        $url = fileUrl($hr, $version);

        app()->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function record(string $action, mixed $actor = null, mixed $object = null, string $result = 'success', bool $critical = false, ?array $scope = null, ?int $version = null, array $metadata = []): ?AuditLog
            {
                throw new AuditFailedException('audit down');
            }
        });

        $this->actingAs($hr)->get($url)->assertStatus(503)->assertHeaderMissing('Content-Disposition');
    });

    it('lets an employee download only their own document', function () {
        $hr = F::user(['DOC.create']);
        $employee = F::user(['DOC.view', 'DOC.download'], [['own']]);
        $mine = stored($hr, ['owner_user_id' => $employee->id]);
        $theirs = stored($hr, ['owner_user_id' => F::user([])->id]);

        $this->actingAs($employee)->get(route('documents.access', $mine))->assertRedirect();
        $this->actingAs($employee)->get(route('documents.access', $theirs))->assertNotFound();
    });
});

describe('preview', function () {
    it('previews pdf and images inline, needs DOC.view only, and refuses other types', function () {
        $hr = F::user(['DOC.create', 'DOC.view']);
        $pdf = stored($hr);
        $png = stored($hr, [], F::png());
        $docx = stored($hr, ['category' => 'cv'], F::docx());

        $url = $this->actingAs($hr)->get(route('documents.access', [$pdf, 'mode' => 'preview']))->headers->get('Location');
        $response = $this->actingAs($hr)->get($url)->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain('inline')->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox');
        $this->actingAs($hr)->get(route('documents.access', [$png, 'mode' => 'preview']))->assertRedirect();
        $this->actingAs($hr)->get(route('documents.access', [$docx, 'mode' => 'preview']))->assertStatus(422);
        $this->actingAs($hr)->get(route('documents.access', $pdf))->assertForbidden(); // unduh butuh izin terpisah
        expect(AuditLog::where('action', 'document.previewed')->count())->toBe(1);
    });
});

describe('list and detail', function () {
    it('limits the list to my scope and filters by category, name, state and retention', function () {
        $hr = F::user(['DOC.create']);
        stored($hr, ['site_id' => 9, 'title' => 'Kontrak Alfa', 'category' => 'identity']);
        stored($hr, ['site_id' => 4, 'title' => 'Kontrak Beta', 'category' => 'identity']);
        stored($hr, ['site_id' => 9, 'title' => 'Sertifikat Gamma', 'category' => 'certificate']);
        $siteNine = F::user(['DOC.view'], [['site', 9]]);

        $this->actingAs($siteNine)->get(route('documents.index'))->assertOk()->assertSee('Kontrak Alfa')->assertSee('Sertifikat Gamma')->assertDontSee('Kontrak Beta');
        $this->actingAs($siteNine)->get(route('documents.index', ['category' => 'certificate']))->assertSee('Sertifikat Gamma')->assertDontSee('Kontrak Alfa');
        $this->actingAs($siteNine)->get(route('documents.index', ['search' => 'Alfa']))->assertSee('Kontrak Alfa')->assertDontSee('Sertifikat Gamma');
        $this->actingAs($siteNine)->get(route('documents.index', ['search' => 'tidak-ada']))->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs($siteNine)->get(route('documents.index', ['state' => 'archived']))->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs(F::user(['DOC.view'], [['company']]))->get(route('documents.index'))->assertSee('Kontrak Beta');
        $this->actingAs(F::user(['DOC.view'], [['subordinates']]))->get(route('documents.index'))->assertDontSee('Kontrak Alfa'); // scope tanpa terjemahan kueri = default deny
    });

    it('shows an empty state when there are no documents at all', function () {
        $this->actingAs(F::user(['DOC.view']))->get(route('documents.index'))->assertOk()->assertSee(__('doc::doc.ui.empty_title'));
    });

    it('shows the detail with versions only to people in scope; download buttons need DOC.download', function () {
        $hr = F::user(['DOC.create']);
        $version = stored($hr, ['site_id' => 9]);
        $document = $version->document;

        $this->actingAs(F::user(['DOC.view'], [['site', 9]]))->get(route('documents.show', $document))->assertOk()->assertSee('rahasia.pdf')->assertDontSee(__('doc::doc.ui.download'));
        $this->actingAs(F::user(['DOC.view', 'DOC.download'], [['site', 9]]))->get(route('documents.show', $document))->assertSee(__('doc::doc.ui.download'));
        $this->actingAs(F::user(['DOC.view'], [['site', 4]]))->get(route('documents.show', $document))->assertNotFound();
        $this->actingAs(F::user([]))->get(route('documents.show', $document))->assertForbidden();
    });

    it('uploads and archives through the pages', function () {
        $hr = F::user(['DOC.create', 'DOC.view', 'DOC.archive', 'DOC.update']);

        $this->actingAs($hr)->post(route('documents.store'), ['category' => 'identity', 'title' => 'Via halaman', 'file' => F::pdf('a.pdf'), 'key' => 'u1'])->assertSessionHas('feedback.type', 'success');
        $document = Document::sole();
        expect($document->title)->toBe('Via halaman')->and($document->versions()->first()->status)->toBe('available');

        $this->actingAs($hr)->post(route('documents.versions.store', $document), ['file' => F::pdf('b.pdf'), 'key' => 'u2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->post(route('documents.store'), ['category' => 'identity', 'file' => UploadedFile::fake()->createWithContent('x.exe', 'MZ'), 'key' => 'u3'])->assertSessionHasErrors('file');
        $this->actingAs($hr)->post(route('documents.archive', $document), ['reason' => 'tutup', 'key' => 'u4'])->assertSessionHas('feedback.type', 'success');
        expect($document->fresh()->status)->toBe('archived');
        $this->actingAs($hr)->get(route('documents.index'))->assertDontSee('Via halaman');
        $this->actingAs($hr)->get(route('documents.index', ['state' => 'archived']))->assertSee('Via halaman');
    });
});

describe('storage', function () {
    it('keeps files private: no public URL, no public disk, no served path', function () {
        $disk = config('filesystems.disks.documents');

        expect($disk['visibility'])->toBe('private')->and($disk)->not->toHaveKey('url')->and($disk['driver'])->toBe('local')->and($disk['root'])->toContain('private');
        expect(Storage::disk('documents')->exists('tidak-ada'))->toBeFalse();
    });
});
