<?php

namespace App\Modules\Document\Scanning;

use Throwable;
use ZipArchive;

/**
 * TODO-DEC-08: implementasi SEMENTARA. Pemeriksaan heuristik, BUKAN antivirus: tidak mengenali malware yang disamarkan.
 * Menolak: executable/skrip (MZ, ELF, shebang), PDF dengan JavaScript/Launch/berkas tertanam, gambar dan PDF yang memuat
 * tag skrip atau PHP, dan DOCX bermakro, berobjek tertanam, struktur tidak sah, atau mirip zip bomb.
 */
class BuiltinHeuristicScanner implements MalwareScanner
{
    private const ENGINE = 'builtin-heuristic';

    private const MAX_ENTRIES = 1000;

    private const MAX_UNCOMPRESSED = 200 * 1024 * 1024;

    private const MAX_RATIO = 100;

    public function scan(string $path, string $extension): ScanResult
    {
        try {
            $head = (string) file_get_contents($path, false, null, 0, 8);

            if (str_starts_with($head, 'MZ') || str_starts_with($head, "\x7FELF") || str_starts_with($head, '#!')) {
                return ScanResult::infected(self::ENGINE, 'executable');
            }

            return match ($extension) {
                'pdf' => $this->pdf($path),
                'jpg', 'jpeg', 'png' => $this->image($path),
                'docx' => $this->docx($path),
                default => ScanResult::infected(self::ENGINE, 'unsupported_type'),
            };
        } catch (Throwable $e) {
            return ScanResult::error(self::ENGINE, mb_substr($e->getMessage(), 0, 190));
        }
    }

    private function pdf(string $path): ScanResult
    {
        $content = (string) file_get_contents($path);

        if (! str_starts_with($content, '%PDF-')) {
            return ScanResult::infected(self::ENGINE, 'pdf_structure');
        }

        foreach (['/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/OpenAction', '/RichMedia'] as $marker) {
            if (str_contains($content, $marker)) {
                return ScanResult::infected(self::ENGINE, 'pdf_active_content');
            }
        }

        return $this->scriptTags($content);
    }

    private function image(string $path): ScanResult
    {
        return $this->scriptTags((string) file_get_contents($path));
    }

    /**
     * Hanya penanda panjang: gambar dan aliran PDF terkompresi adalah data biner acak, sehingga `<%` atau `<?=` hampir pasti
     * muncul kebetulan pada berkas ratusan KB ke atas dan menolak foto ponsel yang sah. Berkas disimpan privat dan tidak
     * pernah dieksekusi.
     */
    private function scriptTags(string $content): ScanResult
    {
        foreach (['<?php', '<script'] as $marker) {
            if (stripos($content, $marker) !== false) {
                return ScanResult::infected(self::ENGINE, 'embedded_script');
            }
        }

        return ScanResult::clean(self::ENGINE);
    }

    private function docx(string $path): ScanResult
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return ScanResult::infected(self::ENGINE, 'docx_structure');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return ScanResult::infected(self::ENGINE, 'zip_bomb');
            }

            $total = 0;
            $hasDocument = false;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = strtolower((string) $stat['name']);
                $total += (int) $stat['size'];

                if ($name === 'word/document.xml') {
                    $hasDocument = true;
                }

                if (str_contains($name, 'vbaproject') || str_contains($name, '/embeddings/') || preg_match('/\.(exe|dll|js|vbs|bat|cmd|ps1|jar|scr)$/', $name)) {
                    return ScanResult::infected(self::ENGINE, 'office_active_content');
                }

                if ($stat['comp_size'] > 0 && $stat['size'] / $stat['comp_size'] > self::MAX_RATIO && $stat['size'] > 1024 * 1024) {
                    return ScanResult::infected(self::ENGINE, 'zip_bomb');
                }
            }

            if ($total > self::MAX_UNCOMPRESSED) {
                return ScanResult::infected(self::ENGINE, 'zip_bomb');
            }

            return $hasDocument ? ScanResult::clean(self::ENGINE) : ScanResult::infected(self::ENGINE, 'docx_structure');
        } finally {
            $zip->close();
        }
    }
}
