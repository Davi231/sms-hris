<?php

use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Console\ScanPendingCommand;
use App\Modules\Document\Jobs\ScanDocumentVersion;
use App\Modules\Document\Models\DocumentVersion;
use App\Modules\Document\Scanning\BuiltinHeuristicScanner;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\Scanning\ScanResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocumentFixtures as F;

/*
| Pemindai: antarmuka MalwareScanner dengan implementasi sementara (TODO-DEC-08), fail closed, dan pemindaian ulang terjadwal.
*/

beforeEach(fn () => F::boot());

function scanFile(string $content, string $extension): ScanResult
{
    $path = tempnam(sys_get_temp_dir(), 'scan');
    file_put_contents($path, $content);

    try {
        return (new BuiltinHeuristicScanner)->scan($path, $extension);
    } finally {
        unlink($path);
    }
}

it('is the bound implementation of the scanner interface (swappable once the client chooses an AV)', function () {
    expect(app(MalwareScanner::class))->toBeInstanceOf(BuiltinHeuristicScanner::class);
});

it('flags executables and scripts whatever the extension claims', function (string $content, string $ext, string $detail) {
    $result = scanFile($content, $ext);

    expect($result->status)->toBe('infected')->and($result->detail)->toBe($detail);
})->with([
    'windows executable' => ["MZ\x90\x00 program", 'pdf', 'executable'],
    'elf binary' => ["\x7FELF\x02\x01", 'png', 'executable'],
    'shebang script' => ["#!/bin/sh\nrm -rf /", 'pdf', 'executable'],
    'pdf javascript' => ["%PDF-1.4\n/JavaScript (x)\n", 'pdf', 'pdf_active_content'],
    'pdf embedded file' => ["%PDF-1.4\n/EmbeddedFile\n", 'pdf', 'pdf_active_content'],
    'not a pdf' => ['hello', 'pdf', 'pdf_structure'],
    'script in image' => ["\x89PNG\r\n\x1a\n<script>alert(1)</script>", 'png', 'embedded_script'],
    'php in jpeg' => ["\xFF\xD8\xFF\xE0 <?PHP system('id'); \xFF\xD9", 'jpg', 'embedded_script'],
    'php in pdf' => ["%PDF-1.4\n<?php echo 1; ?>\n%%EOF", 'pdf', 'embedded_script'],
    'unsupported type' => ['abc', 'exe', 'unsupported_type'],
]);

// Regresi: penanda 2-3 byte muncul kebetulan di data biner, sehingga foto ponsel dan PDF besar selalu ditolak.
it('does not reject real photos or compressed pdfs for short byte sequences found by chance', function (string $extension, string $head) {
    expect(scanFile($head."\x00\x13<%\x9A\x01<?=\xF2\x07", $extension)->isClean())->toBeTrue();
})->with([['jpg', "\xFF\xD8\xFF\xE0"], ['jpeg', "\xFF\xD8\xFF\xE0"], ['png', "\x89PNG\r\n\x1a\n"], ['pdf', "%PDF-1.4\nstream\n"]]);

it('accepts a camera sized photo', function () {
    // Derau acak 1,5 MB: urutan seperti `<%` pasti ada, dan berkas tetap harus lolos.
    mt_srand(20261130);
    $noise = '';

    for ($i = 0; $i < 400_000; $i++) {
        $noise .= pack('N', mt_rand());
    }

    mt_srand();

    expect(str_contains($noise, '<%'))->toBeTrue()->and(scanFile("\xFF\xD8\xFF\xE0".$noise, 'jpg')->isClean())->toBeTrue();
});

it('passes a plain pdf and a plain image', function () {
    expect(scanFile("%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF", 'pdf')->isClean())->toBeTrue();
    $png = F::png();
    expect(scanFile(file_get_contents($png->getRealPath()), 'png')->isClean())->toBeTrue();
});

it('flags a corrupt or oversized-entry docx', function () {
    expect(scanFile('bukan zip', 'docx')->detail)->toBe('docx_structure');
});

it('does nothing for a version that is not in quarantine (running the job twice has one effect)', function () {
    $hr = F::user(['DOC.create']);
    $version = app(UploadDocument::class)->handle($hr, F::pdf(), ['category' => 'identity', 'owner_user_id' => $hr->id], 'sc-1')->fresh();

    expect($version->status)->toBe('available');
    ScanDocumentVersion::dispatchSync($version->id);
    expect($version->fresh()->status)->toBe('available')->and(DocumentVersion::count())->toBe(1);
});

it('rescans versions stuck in quarantine through documents:scan-pending, after the waiting time', function () {
    $hr = F::user(['DOC.create']);
    app()->bind(MalwareScanner::class, fn () => new class implements MalwareScanner
    {
        public function scan(string $path, string $extension): ScanResult
        {
            return ScanResult::error('test', 'down');
        }
    });
    $version = app(UploadDocument::class)->handle($hr, F::pdf(), ['category' => 'identity', 'owner_user_id' => $hr->id], 'sc-2')->fresh();
    expect($version->status)->toBe('quarantine');

    app()->bind(MalwareScanner::class, BuiltinHeuristicScanner::class);

    Artisan::call('documents:scan-pending'); // belum 5 menit: tidak disentuh
    expect($version->fresh()->status)->toBe('quarantine');

    Artisan::call('documents:scan-pending', ['--minutes' => 0]);
    expect($version->fresh()->status)->toBe('available');
    expect(ScanPendingCommand::class)->toBeString();
});

it('fails closed when the stored object is missing', function () {
    $hr = F::user(['DOC.create']);
    app()->bind(MalwareScanner::class, fn () => new class implements MalwareScanner
    {
        public function scan(string $path, string $extension): ScanResult
        {
            return ScanResult::error('test', 'down');
        }
    });
    $version = app(UploadDocument::class)->handle($hr, F::pdf(), ['category' => 'identity', 'owner_user_id' => $hr->id], 'sc-3')->fresh();
    Storage::disk('documents')->delete($version->storage_path);
    app()->bind(MalwareScanner::class, BuiltinHeuristicScanner::class);

    ScanDocumentVersion::dispatchSync($version->id);

    expect($version->fresh()->status)->toBe('quarantine')->and($version->fresh()->scan_result)->toBe('error');
});
