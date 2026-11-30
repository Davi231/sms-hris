<?php

namespace App\Modules\Helpdesk;

use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\UploadValidator;
use App\Modules\Helpdesk\Models\TicketMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lampiran tiket: disk privat, diperiksa ukuran, ekstensi, MIME isi, dan pemindai. */
class TicketAttachments
{
    public function __construct(private readonly UploadValidator $validator, private readonly MalwareScanner $scanner) {}

    /** @return array<string, string> kolom lampiran; kosong bila tanpa berkas */
    public function store(?UploadedFile $file): array
    {
        if ($file === null) {
            return [];
        }

        try {
            $checked = $this->validator->validate($file, 'other');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['attachment' => collect($e->errors())->flatten()->all()]);
        }

        if (! $this->scanner->scan($file->getRealPath(), $checked['extension'])->isClean()) {
            TicketAccess::fail('attachment', 'unsafe');
        }

        $path = 'tickets/'.now()->format('Y/m').'/'.Str::ulid().'.'.$checked['extension'];
        Storage::disk('helpdesk')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['attachment_path' => $path, 'attachment_name' => $checked['name'], 'attachment_mime' => $checked['mime'], 'attachment_sha256' => $checked['sha256']];
    }

    public function forget(array $stored): void
    {
        if (isset($stored['attachment_path'])) {
            Storage::disk('helpdesk')->delete($stored['attachment_path']);
        }
    }

    public function download(TicketMessage $message): StreamedResponse
    {
        abort_unless($message->attachment_path !== null && Storage::disk('helpdesk')->exists($message->attachment_path), 404);

        return Storage::disk('helpdesk')->download($message->attachment_path, $message->attachment_name,
            ['Content-Type' => $message->attachment_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
