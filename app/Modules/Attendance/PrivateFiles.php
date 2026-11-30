<?php

namespace App\Modules\Attendance;

use App\Modules\Document\Scanning\MalwareScanner;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Selfie dan bukti koreksi pada disk privat `attendance` (tanpa URL publik), nama acak. Gambar selalu disandi ulang ke JPEG sehingga metadata
 * (termasuk koordinat di EXIF) dan muatan sisipan terbuang. TODO-DEC-02: retensi foto belum diputuskan; tidak ada penghapusan otomatis.
 */
class PrivateFiles
{
    public const MAX_KB = 5120;

    private const MAX_SIDE = 1280;

    /** Batas teknis agar gambar berdimensi raksasa tidak menghabiskan memori saat disandi ulang. */
    private const MAX_PIXELS = 40000000;

    public function __construct(private readonly MalwareScanner $scanner) {}

    /** @return array{path: string, mime: string, sha256: string} */
    public function image(?UploadedFile $file, string $folder, string $field, string $disk = 'attendance', int $maxKb = self::MAX_KB): array
    {
        [$path, $mime] = $this->inspect($file, $field, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], $maxKb);
        $size = @getimagesize($path);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            $this->fail($field);
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if ($source === false) {
            $this->fail($field);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        ob_start();
        imagejpeg($target, null, 82);

        return $this->put((string) ob_get_clean(), $folder, 'jpg', 'image/jpeg', $disk);
    }

    /** Bukti koreksi atau lampiran cuti: gambar atau PDF. @return array{path: string, mime: string, sha256: string} */
    public function evidence(?UploadedFile $file, string $field, string $folder = 'evidence', string $disk = 'attendance'): array
    {
        if ($file !== null && $file->isValid() && (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) === 'application/pdf') {
            [$path] = $this->inspect($file, $field, ['application/pdf' => 'pdf']);

            return $this->put((string) file_get_contents($path), $folder, 'pdf', 'application/pdf', $disk);
        }

        return $this->image($file, $folder, $field, $disk);
    }

    public function delete(?string $path, string $disk = 'attendance'): void
    {
        if ($path !== null) {
            Storage::disk($disk)->delete($path);
        }
    }

    /** @param array<string, string> $allowed MIME isi => ekstensi @return array{0: string, 1: string} */
    private function inspect(?UploadedFile $file, string $field, array $allowed, int $maxKb = self::MAX_KB): array
    {
        if ($file === null || ! $file->isValid() || $file->getSize() === 0 || $file->getSize() > $maxKb * 1024) {
            $this->fail($field);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! isset($allowed[$mime]) || ! $this->scanner->scan($file->getRealPath(), $allowed[$mime])->isClean()) {
            $this->fail($field);
        }

        return [$file->getRealPath(), $mime];
    }

    /** @return array{path: string, mime: string, sha256: string} */
    private function put(string $content, string $folder, string $extension, string $mime, string $disk): array
    {
        $path = $folder.'/'.now()->format('Y/m').'/'.Str::ulid().'.'.$extension;
        Storage::disk($disk)->put($path, $content);

        return ['path' => $path, 'mime' => $mime, 'sha256' => hash('sha256', $content)];
    }

    private function fail(string $field): never
    {
        throw ValidationException::withMessages([$field => __('att::att.errors.file', ['max' => (int) (self::MAX_KB / 1024)])]);
    }
}
