<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Document\Actions\ArchiveDocument;
use App\Modules\Document\Actions\FinalizeDocument;
use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Actions\UploadNewVersion;
use App\Modules\Document\Exceptions\FinalDocumentException;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\Scanning\ScanResult;
use App\Modules\Notification\Models\InboxMessage;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\DocumentFixtures as F;

/*
| DOC-002/003/004: unggah privat, validasi (ukuran, ekstensi, MIME isi), karantina + pemindaian, versi, final, arsip.
*/

beforeEach(fn () => F::boot());

function upload(?User $actor = null, ?UploadedFile $file = null, array $meta = [], ?string $key = null): ?DocumentVersion
{
    $actor ??= F::user(['DOC.create', 'DOC.view']);

    return app(UploadDocument::class)->handle($actor, $file ?? F::pdf(), $meta + ['category' => 'identity', 'owner_user_id' => $actor->id], $key ?? 'k-'.uniqid());
}

/** Byte PNG sungguhan (objek fake harus tetap hidup selama dibaca). */
function pngBytes(): string
{
    $file = F::png();

    return file_get_contents($file->getRealPath());
}

describe('upload', function () {
    it('stores a private object under a random name, scans it, and makes it available', function () {
        $actor = F::user(['DOC.create']);

        $version = upload($actor, F::pdf('KTP Siti.pdf'), ['title' => 'KTP Siti'])->fresh();

        expect($version->status)->toBe('available')->and($version->version)->toBe(1)->and($version->mime)->toBe('application/pdf')->and($version->extension)->toBe('pdf')
            ->and($version->sha256)->toHaveLength(64)->and($version->scan_result)->toBe('clean')->and($version->scan_engine)->toBe('builtin-heuristic')
            ->and($version->storage_path)->not->toContain('KTP')->and($version->storage_path)->not->toContain('pdf');
        Storage::disk('documents')->assertExists($version->storage_path);
        expect($version->document->current_version_id)->toBe($version->id)->and($version->document->title)->toBe('KTP Siti')->and($version->document->owner_user_id)->toBe($actor->id);
        $entry = AuditLog::where('action', 'document.uploaded')->sole();
        expect($entry->critical)->toBeTrue()->and($entry->metadata['sha256'])->toBe($version->sha256);
    });

    it('keeps the file in quarantine, unavailable, while it has not been scanned', function () {
        app()->bind(MalwareScanner::class, fn () => new class implements MalwareScanner
        {
            public function scan(string $path, string $extension): ScanResult
            {
                return ScanResult::error('test', 'scanner down');
            }
        });

        $version = upload()->fresh();

        expect($version->status)->toBe('quarantine')->and($version->scan_result)->toBe('error')->and($version->isDownloadable())->toBeFalse()->and($version->document->current_version_id)->toBeNull();
    });

    it('rejects a dangerous file, deletes its bytes, keeps the metadata, and tells the uploader without naming the file', function () {
        $actor = F::user(['DOC.create']);
        $version = upload($actor, F::pdf('laporan.pdf', '/JavaScript (app.alert(1))'))->fresh();

        expect($version->status)->toBe('rejected')->and($version->storage_path)->toBeNull()->and($version->scan_result)->toBe('infected')->and($version->scan_detail)->toBe('pdf_active_content')
            ->and($version->isDownloadable())->toBeFalse();
        expect(Storage::disk('documents')->allFiles())->toBe([]);
        $message = InboxMessage::where('recipient_id', $actor->id)->sole();
        expect($message->event_key)->toBe('document.rejected')->and(json_encode($message->params))->not->toContain('laporan');
        expect(AuditLog::where('action', 'document.rejected')->exists())->toBeTrue();
    });

    it('validates size, extension, content type and file name', function (UploadedFile|Closure $file, string $category) {
        $file = $file instanceof Closure ? $file() : $file;
        $actor = F::user(['DOC.create']);

        expect(fn () => upload($actor, $file, ['category' => $category]))->toThrow(ValidationException::class)
            ->and(Document::count())->toBe(0)->and(Storage::disk('documents')->allFiles())->toBe([]);
    })->with([
        'empty file' => [fn () => UploadedFile::fake()->createWithContent('a.pdf', ''), 'identity'],
        'executable extension' => [fn () => UploadedFile::fake()->createWithContent('a.exe', 'MZ....'), 'identity'],
        'php disguised by double extension' => [fn () => F::pdf('foto.php.pdf'), 'identity'],
        'png content named pdf' => [fn () => UploadedFile::fake()->createWithContent('a.pdf', pngBytes()), 'identity'],
        'text named pdf' => [fn () => UploadedFile::fake()->createWithContent('a.pdf', 'bukan pdf sama sekali'), 'identity'],
        'extension not allowed for the category' => [fn () => F::docx('a.docx'), 'identity'],
        'unknown category' => [fn () => F::pdf(), 'rahasia'],
        'no extension' => [fn () => UploadedFile::fake()->createWithContent('berkas', '%PDF-1.4 x'), 'identity'],
    ]);

    it('enforces the size limit from the configuration parameter', function () {
        SystemParameter::create(['key' => 'doc.max_size_kb', 'value' => 100, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        $big = UploadedFile::fake()->createWithContent('besar.pdf', "%PDF-1.4\n".str_repeat('a', 120 * 1024));

        expect(fn () => upload(null, $big))->toThrow(ValidationException::class);
    });

    it('allows docx where the category permits it and rejects macros or missing document.xml', function () {
        $actor = F::user(['DOC.create']);

        expect(upload($actor, F::docx(), ['category' => 'cv'])->fresh()->status)->toBe('available')
            ->and(upload($actor, F::docx('m.docx', ['word/vbaProject.bin' => 'x']), ['category' => 'cv'])->fresh()->status)->toBe('rejected')
            ->and(upload($actor, F::docx('s.docx', ['word/document.xml' => '<w:document/>', 'word/embeddings/oleObject1.bin' => 'x']), ['category' => 'cv'])->fresh()->status)->toBe('rejected');
    });

    it('rejects scripts hidden inside an image', function () {
        $png = UploadedFile::fake()->createWithContent('x.png', pngBytes()."<?php system(\$_GET['c']); ?>");

        expect(upload(null, $png)->fresh()->status)->toBe('rejected');
    });

    it('needs DOC.create and the right scope for the owner', function () {
        expect(fn () => upload(F::user(['DOC.view'])))->toThrow(AuthorizationException::class);

        $siteNine = F::user(['DOC.create'], [['site', 9]]);
        expect(upload($siteNine, null, ['site_id' => 9])->fresh()->status)->toBe('available')
            ->and(fn () => upload($siteNine, null, ['site_id' => 4]))->toThrow(AuthorizationException::class)
            ->and(Document::count())->toBe(1);
    });

    it('lets an employee upload only for themselves (own scope)', function () {
        $employee = F::user(['DOC.create'], [['own']]);
        $other = F::user([]);

        expect(upload($employee, null, ['owner_user_id' => $employee->id])->fresh()->document->owner_user_id)->toBe($employee->id)
            ->and(fn () => upload($employee, null, ['owner_user_id' => $other->id]))->toThrow(AuthorizationException::class);
    });

    it('rejects an unregistered owner type', function () {
        expect(fn () => upload(null, null, ['owner_type' => 'rahasia']))->toThrow(ValidationException::class);
    });

    it('runs once for the same idempotency key', function () {
        $actor = F::user(['DOC.create']);

        $first = upload($actor, null, [], 'same');
        $second = upload($actor, null, [], 'same');

        expect($first)->not->toBeNull()->and($second)->toBeNull()->and(Document::count())->toBe(1)->and(count(Storage::disk('documents')->allFiles()))->toBe(1);
    });
});

describe('versions', function () {
    it('keeps the old version available until the new one is clean, then supersedes it', function () {
        $actor = F::user(['DOC.create', 'DOC.update']);
        $v1 = upload($actor)->fresh();

        $v2 = app(UploadNewVersion::class)->handle($actor, $v1->document, F::pdf('baru.pdf'), 'v2')->fresh();

        expect($v2->version)->toBe(2)->and($v2->status)->toBe('available')->and($v1->fresh()->status)->toBe('superseded')->and($v1->document->fresh()->current_version_id)->toBe($v2->id);
        Storage::disk('documents')->assertExists($v1->storage_path); // versi lama tetap tersimpan
    });

    it('does not supersede the old version when the new one is rejected', function () {
        $actor = F::user(['DOC.create', 'DOC.update']);
        $v1 = upload($actor)->fresh();

        $v2 = app(UploadNewVersion::class)->handle($actor, $v1->document, F::pdf('baru.pdf', '/Launch'), 'v2')->fresh();

        expect($v2->status)->toBe('rejected')->and($v1->fresh()->status)->toBe('available')->and($v1->document->fresh()->current_version_id)->toBe($v1->id);
    });

    it('needs DOC.update, an active document, and refuses a document that has a final version', function () {
        $actor = F::user(['DOC.create', 'DOC.update', 'DOC.archive']);
        $v1 = upload($actor)->fresh();
        $new = fn () => app(UploadNewVersion::class)->handle($actor, $v1->document, F::pdf('baru.pdf'), 'v-'.uniqid());

        expect(fn () => app(UploadNewVersion::class)->handle(F::user(['DOC.view']), $v1->document, F::pdf(), 'x'))->toThrow(AuthorizationException::class);

        app(FinalizeDocument::class)->handle($actor, $v1, 'f1');
        expect($new)->toThrow(ValidationException::class);

        $other = upload($actor)->fresh();
        app(ArchiveDocument::class)->handle($actor, $other->document, 'selesai', 'a1');
        expect(fn () => app(UploadNewVersion::class)->handle($actor, $other->document, F::pdf(), 'y'))->toThrow(ValidationException::class);
    });
});

describe('final and archive', function () {
    it('makes a final version immutable: content cannot change and it cannot be deleted', function () {
        $actor = F::user(['DOC.create', 'DOC.update']);
        $version = upload($actor)->fresh();

        $final = app(FinalizeDocument::class)->handle($actor, $version, 'f1');

        expect($final->is_final)->toBeTrue()->and($final->finalized_at)->not->toBeNull();
        expect(fn () => $final->update(['sha256' => str_repeat('0', 64)]))->toThrow(FinalDocumentException::class)
            ->and(fn () => $final->update(['storage_path' => 'lain']))->toThrow(FinalDocumentException::class)
            ->and(fn () => $final->delete())->toThrow(FinalDocumentException::class);
        expect($final->fresh()->sha256)->toBe($version->sha256);
        expect(AuditLog::where('action', 'document.finalized')->exists())->toBeTrue();
    });

    it('only finalises an available version and needs DOC.update', function () {
        $actor = F::user(['DOC.create', 'DOC.update']);
        $rejected = upload($actor, F::pdf('x.pdf', '/JS'))->fresh();
        $ok = upload($actor)->fresh();

        expect(fn () => app(FinalizeDocument::class)->handle($actor, $rejected, 'f1'))->toThrow(ValidationException::class)
            ->and(fn () => app(FinalizeDocument::class)->handle(F::user(['DOC.view']), $ok, 'f2'))->toThrow(AuthorizationException::class);
    });

    it('archives a document without deleting anything; needs DOC.archive and a reason', function () {
        $actor = F::user(['DOC.create', 'DOC.archive']);
        $version = upload($actor)->fresh();

        expect(fn () => app(ArchiveDocument::class)->handle(F::user(['DOC.view']), $version->document, 'x', 'a0'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ArchiveDocument::class)->handle($actor, $version->document, ' ', 'a1'))->toThrow(ValidationException::class);

        $archived = app(ArchiveDocument::class)->handle($actor, $version->document, 'Sudah tidak berlaku', 'a2');

        expect($archived->status)->toBe('archived')->and($version->fresh()->status)->toBe('archived')->and($version->fresh()->isDownloadable())->toBeTrue();
        Storage::disk('documents')->assertExists($version->storage_path);
        expect(AuditLog::where('action', 'document.archived')->sole()->critical)->toBeTrue();
    });

    it('never deletes a document through the model layer (no delete route or action)', function () {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'documents') && in_array('DELETE', $r->methods(), true));

        expect($routes)->toHaveCount(0);
    });
});

describe('retention', function () {
    it('leaves the retention date empty until a policy is configured, then dates new documents', function () {
        expect(upload()->fresh()->document->retention_until)->toBeNull();

        SystemParameter::create(['key' => 'doc.retention_months', 'value' => 12, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        expect(upload()->fresh()->document->retention_until->toDateString())->toBe(BusinessDate::now()->addMonths(12)->toDateString());
    });
});
