<?php

namespace App\Support\Documents;

/** PDF teks sederhana (A4, Helvetica, baris dibungkus, banyak halaman). Cukup untuk kontrak dan slip tanpa pustaka tambahan. TODO-ASSET: kop resmi. */
final class SimplePdf
{
    private const WIDTH = 92;

    private const PER_PAGE = 52;

    public static function make(string $text): string
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            foreach (explode("\n", wordwrap($line, self::WIDTH, "\n", true)) as $part) {
                $lines[] = $part;
            }
        }

        $pages = array_chunk($lines ?: [''], self::PER_PAGE);
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        $id = 4;

        foreach ($pages as $page) {
            $stream = "BT /F1 10 Tf 14 TL 50 790 Td\n";

            foreach ($page as $line) {
                $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $line) ?: '';
                $stream .= '('.strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).") Tj T*\n";
            }

            $stream .= 'ET';
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $kids[] = $id.' 0 R';
            $id += 2;
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);
        $out = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($out);
            $out .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $out .= sprintf("%010d 00000 n \n", $offset);
        }

        return $out.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
