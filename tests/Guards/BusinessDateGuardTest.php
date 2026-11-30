<?php

use Illuminate\Support\Facades\File;

/*
| GUARD — "hari ini" tidak dihitung dari zona aplikasi (UTC). Tanggal tingkat perusahaan lewat App\Support\Time\BusinessDate;
| tanggal site lewat Site::today() atau now($timezone). Waktu absolut (now() untuk stempel waktu) tetap boleh.
*/

/** @return list<string> "berkas:baris: kode" yang menurunkan tanggal dari now() tanpa zona */
function utcDateUsages(): array
{
    $patterns = [
        '/\bnow\(\)\s*->\s*(toDateString|startOfDay|format\(\'Y-m-d\')/',
        '/\?\?=?\s*now\(\)\)?\s*(;|,|\)\s*->\s*toDateString)/',
        '/\b(effectiveOn|positionsOn|unitsOn|activeOn|linesOn|subordinateIds)\([^;]*\bnow\(\)/',
        '/->\s*on\(\$\w+,\s*now\(\)\)/',
        '/(?<!function )\b(Carbon::today|today)\(\)/', // deklarasi "function today()" bukan pemakaian
    ];
    $found = [];

    foreach ([app_path(), resource_path('views')] as $root) {
        foreach (File::allFiles($root) as $file) {
            $path = $file->getPathname();

            if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/') || str_ends_with($path, 'Support/Time/BusinessDate.php')) {
                continue;
            }

            foreach (explode("\n", $file->getContents()) as $number => $line) {
                // Yang sah: BusinessDate, "->today()" (Site::today(), zona site), dan stempel waktu absolut pada kolom *_at.
                $code = preg_replace('/\w+_at\s*\?\?=\s*now\(\)/', '', str_replace(['BusinessDate::today()', 'BusinessDate::now()', '->today()'], '', $line));

                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $code)) {
                        $found[] = str_replace(base_path().'/', '', $path).':'.($number + 1).': '.trim($line);
                        break;
                    }
                }
            }
        }
    }

    return $found;
}

it('never derives a calendar date from the application time zone', function () {
    expect(utcDateUsages())->toBe([]);
});
