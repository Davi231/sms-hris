<?php

use Illuminate\Support\Facades\File;

/*
| GUARD — tampilan tidak memformat tanggal sendiri: semua lewat App\Support\Locale\DateText agar mengikuti locale dan zona yang benar.
| Nilai isian `<input type="date">` memakai toDateString() dan tidak terkena aturan ini.
*/

it('formats no date by hand in any view', function () {
    $found = [];
    $roots = array_merge([resource_path('views')], glob(app_path('Modules/*/resources/views')) ?: []);

    foreach ($roots as $root) {
        foreach (File::allFiles($root) as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                if (preg_match('/->\s*(format|translatedFormat|isoFormat)\(\s*[\'"][^\'"]*([Yy]|ll|LL|D MMM)|->toDateTimeString\(/', $line)) {
                    $found[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($number + 1);
                }
            }
        }
    }

    expect($found)->toBe([]);
});
