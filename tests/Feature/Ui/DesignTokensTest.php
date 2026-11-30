<?php

/*
| Menjaga aturan design system (CLAUDE.md, "UI dan design system"):
|  - token warna sesuai tabel dan hanya didefinisikan di app.css;
|  - kontras pasangan yang dipakai memenuhi AA (angka dihitung, bukan dikira);
|  - tidak ada hex di komponen/layout/JS;
|  - tidak ada teks putih di atas accent atau bright.
*/

function themeColors(): array
{
    $css = file_get_contents(resource_path('css/app.css'));
    preg_match('/@theme\s*\{(.*?)\n\}/s', $css, $block);
    preg_match_all('/--color-([a-z-]+):\s*(#[0-9a-fA-F]{6});/', $block[1], $m);

    return array_combine($m[1], array_map('strtolower', $m[2]));
}

function luminance(string $hex): float
{
    [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
    $f = fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;

    return 0.2126 * $f($r) + 0.7152 * $f($g) + 0.0722 * $f($b);
}

function contrast(string $a, string $b): float
{
    [$hi, $lo] = [max(luminance($a), luminance($b)), min(luminance($a), luminance($b))];

    return ($hi + 0.05) / ($lo + 0.05);
}

/** @return list<string> file Blade/JS di komponen, layout, halaman auth, dev, dan JS */
function uiSourceFiles(): array
{
    // Termasuk view modul (app/Modules/*/resources/views).
    $dirs = array_merge(
        [resource_path('views/components'), resource_path('views/errors'), resource_path('views/dev'), resource_path('js')],
        glob(app_path('Modules/*/resources/views'), GLOB_ONLYDIR) ?: [],
    );
    $files = [];

    foreach ($dirs as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/\.(blade\.php|js)$/', $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

/** Teks putih di atas accent/bright dalam satu string kelas. */
function whiteOnForbidden(string $source): array
{
    preg_match_all('/([\'"])((?:(?!\1).)*)\1/s', $source, $m);

    return array_values(array_filter($m[2], fn ($classes) => preg_match('/(?<![\w-])text-white(?![\w-])/', $classes)
        // before:/after: = dekorasi pseudo-elemen, bukan latar teks
        && preg_match('/(?<![\w-])(?<!before:)(?<!after:)bg-(accent|bright)(?![\w-])/', $classes)));
}

it('defines the brand tokens from CLAUDE.md', function () {
    expect(themeColors())->toMatchArray([
        'navy' => '#0b1f4d', 'royal' => '#164a96', 'bright' => '#1e7bff', 'soft' => '#5eb6ff',
        'light' => '#eef4ff', 'surface' => '#f5f8ff', 'accent' => '#ff8a00', 'accent-soft' => '#ffc166',
        'accent-strong' => '#c25e00',
    ]);
});

it('keeps the contrast of every text pair at WCAG AA', function (string $fg, string $bg, float $min) {
    $c = themeColors();

    expect(contrast($c[$fg], $c[$bg]))->toBeGreaterThanOrEqual($min, "{$fg} on {$bg}");
})->with([
    'navy on surface' => ['navy', 'surface', 4.5],
    'navy on light' => ['navy', 'light', 4.5],
    'royal on light (link)' => ['royal', 'light', 4.5],
    'muted on surface' => ['muted', 'surface', 4.5],
    'muted on light' => ['muted', 'light', 4.5],
    'on-navy on navy' => ['on-navy', 'navy', 4.5],
    'on-navy on royal' => ['on-navy', 'royal', 4.5],
    'navy on accent (button)' => ['navy', 'accent', 4.5],
    'pending chip' => ['pending', 'pending-bg', 4.5],
    'approved chip' => ['approved', 'approved-bg', 4.5],
    'new chip' => ['new', 'new-bg', 4.5],
    'danger chip' => ['danger', 'danger-bg', 4.5],
    'accent on navy (ring, large)' => ['accent', 'navy', 3.0],
    'bright focus ring on surface (UI)' => ['bright', 'surface', 3.0],
    'field border on surface (UI)' => ['field', 'surface', 3.0],
]);

it('keeps white-text pairs at AA and documents the forbidden ones', function () {
    $c = themeColors();
    $white = '#ffffff';

    expect(contrast($white, $c['royal']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrast($white, $c['danger']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrast($white, $c['navy']))->toBeGreaterThanOrEqual(4.5)
        // Dilarang untuk teks biasa (CLAUDE.md): angka ini alasan aturan ada.
        ->and(contrast($white, $c['accent']))->toBeLessThan(3.0)
        ->and(contrast($white, $c['bright']))->toBeLessThan(4.5)
        // accent-strong hanya untuk teks putih tebal besar (>= 3:1).
        ->and(contrast($white, $c['accent-strong']))->toBeGreaterThanOrEqual(3.0);
});

it('has no hex color outside app.css', function () {
    $offenders = [];

    foreach (uiSourceFiles() as $file) {
        // Tautan jangkar (href="#id") bukan warna.
        $source = preg_replace('/(href|aria-controls|for|id)=(["\'])#?[^"\']*\2/', '', file_get_contents($file));

        if (preg_match('/#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b(?![\w-])/', $source, $m)) {
            $offenders[] = str_replace(base_path().'/', '', $file).' => '.$m[0];
        }
    }

    expect($offenders)->toBe([]);
});

it('has no inline color or background styles', function () {
    $offenders = [];

    foreach (uiSourceFiles() as $file) {
        if (preg_match('/style="[^"]*(color|background)/i', file_get_contents($file))) {
            $offenders[] = str_replace(base_path().'/', '', $file);
        }
    }

    expect($offenders)->toBe([]);
});

it('never puts white text on accent or bright backgrounds', function () {
    $offenders = [];

    foreach (uiSourceFiles() as $file) {
        foreach (whiteOnForbidden(file_get_contents($file)) as $classes) {
            $offenders[] = str_replace(base_path().'/', '', $file).' => '.trim($classes);
        }
    }

    expect($offenders)->toBe([]);
});

it('detects white text on accent or bright (the guard itself works)', function () {
    expect(whiteOnForbidden('class="bg-accent text-white"'))->toHaveCount(1)
        ->and(whiteOnForbidden('class="bg-bright px-3 text-white"'))->toHaveCount(1)
        ->and(whiteOnForbidden('class="bg-accent text-navy"'))->toHaveCount(0)
        ->and(whiteOnForbidden('class="bg-accent-soft text-white"'))->toHaveCount(0)
        ->and(whiteOnForbidden('class="bg-royal text-white"'))->toHaveCount(0);
});
