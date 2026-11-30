<?php

namespace App\Modules\Document;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * NFR-03: ukuran, ekstensi, MIME hasil deteksi ISI berkas (bukan kiriman klien), dan nama berkas aman.
 * Pemindaian isi berbahaya dilakukan terpisah oleh MalwareScanner.
 */
class UploadValidator
{
    private const DANGEROUS = ['php', 'phtml', 'phar', 'exe', 'dll', 'js', 'mjs', 'sh', 'bat', 'cmd', 'com', 'scr', 'jar', 'html', 'htm', 'svg', 'hta', 'vbs', 'ps1', 'msi', 'pif', 'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp', 'xml', 'swf', 'lnk'];

    public function __construct(private readonly DocumentCategories $categories) {}

    /** @return array{name: string, extension: string, mime: string, size: int, sha256: string} */
    public function validate(UploadedFile $file, string $category): array
    {
        if (! DocumentCategories::has($category)) {
            $this->fail('category', 'doc::doc.errors.category');
        }

        if (! $file->isValid() || ! is_file($file->getRealPath())) {
            $this->fail('file', 'doc::doc.errors.upload_failed');
        }

        $size = (int) filesize($file->getRealPath());

        if ($size === 0) {
            $this->fail('file', 'doc::doc.errors.empty');
        }

        if ($size > $this->categories->maxBytes()) {
            $this->fail('file', 'doc::doc.errors.too_large', ['max' => (int) ($this->categories->maxBytes() / 1024)]);
        }

        $name = $this->safeName($file->getClientOriginalName());
        $parts = explode('.', $name);
        $extension = count($parts) > 1 ? strtolower(array_pop($parts)) : '';

        if (array_intersect(array_map('strtolower', $parts), self::DANGEROUS) !== []) {
            $this->fail('file', 'doc::doc.errors.double_extension');
        }

        if (! in_array($extension, $this->categories->extensions($category), true) || ! isset(DocumentCategories::SAFE_EXTENSIONS[$extension])) {
            $this->fail('file', 'doc::doc.errors.extension', ['allowed' => implode(', ', $this->categories->extensions($category))]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: 'application/octet-stream';

        if (! in_array($mime, DocumentCategories::SAFE_EXTENSIONS[$extension], true)) {
            $this->fail('file', 'doc::doc.errors.mime');
        }

        return ['name' => $name, 'extension' => $extension, 'mime' => $mime, 'size' => $size, 'sha256' => hash_file('sha256', $file->getRealPath())];
    }

    /** Nama untuk ditampilkan dan dipakai pada unduhan: tanpa jalur, karakter kontrol, atau pemisah jalur. */
    public function safeName(string $original): string
    {
        $name = basename(str_replace('\\', '/', $original));
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?\\\\\/]+/u', '_', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', ' .');

        return mb_substr($name === '' ? 'file' : $name, 0, 150);
    }

    private function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __($key, $replace)]);
    }
}
