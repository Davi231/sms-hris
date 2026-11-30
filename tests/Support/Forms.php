<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

/**
 * Menekan formulir persis seperti yang tampil: halaman dibuka, formulir dicari menurut `action`, nilai bawaan (termasuk kunci idempotensi
 * dan versi) diambil dari halaman, lalu hanya isian pengguna yang ditambahkan. Gagal bila isian tidak ada di formulir, isian wajib
 * masih kosong (peramban akan menahannya), atau server menolak.
 */
final class Forms
{
    /**
     * @param  array<string, mixed>  $fill  nama isian (tanpa `[]`) => nilai; tombol bernama (mis. decision) ikut diisi di sini
     * @param  array<string, mixed>  $match  nilai tersembunyi untuk memilih satu dari beberapa formulir dengan action sama
     */
    public static function submit(TestCase $test, string $page, string $action, array $fill = [], array $match = []): TestResponse
    {
        [$data, $controls, $method] = self::read($test, $page, $action, $match, array_keys($fill));

        foreach ($fill as $name => $value) {
            Assert::assertArrayHasKey($name, $controls, "Formulir {$action} tidak punya isian '{$name}'. Ada: ".implode(', ', array_keys($controls)));
            $data[$name] = $value;
        }

        foreach ($controls as $name => $control) {
            if (! $control['required']) {
                continue;
            }

            $value = $data[$name] ?? null;
            Assert::assertTrue($value instanceof UploadedFile || (is_array($value) ? $value !== [] : trim((string) $value) !== ''), "Isian wajib '{$name}' pada {$action} masih kosong.");

            if ($control['minlength'] > 0) {
                Assert::assertGreaterThanOrEqual($control['minlength'], mb_strlen((string) $value), "Isian '{$name}' lebih pendek dari batas formulir.");
            }
        }

        return $test->from(url($page))->call($method, $action, $data, [], array_filter($data, fn ($v) => $v instanceof UploadedFile));
    }

    /** Kirim lalu pastikan berhasil: dialihkan, tanpa galat validasi, tanpa pesan penolakan. */
    public static function ok(TestCase $test, string $page, string $action, array $fill = [], array $match = []): TestResponse
    {
        $response = self::submit($test, $page, $action, $fill, $match);
        $bag = session('errors');
        $errors = is_object($bag) ? $bag->all() : (array) ($bag ?? []);
        $errors = array_map(fn ($e) => is_string($e) ? $e : $action.': '.json_encode($e), $errors);
        $feedback = session('feedback');

        Assert::assertSame(302, $response->getStatusCode(), "{$action}: HTTP {$response->getStatusCode()} ".($response->exception?->getMessage() ?? ''));
        Assert::assertSame([], $errors, "{$action} ditolak validasi: ".implode(' | ', $errors));
        Assert::assertNotSame('error', $feedback['type'] ?? null, "{$action} ditolak: ".($feedback['message'] ?? ''));
        $test->flushSession(); // pesan tidak terbawa ke halaman berikutnya, dan pengguna berikutnya mulai dengan sesi bersih

        return $response;
    }

    /** @return array{0: array<string, mixed>, 1: array<string, array{required: bool, minlength: int}>, 2: string} */
    private static function read(TestCase $test, string $page, string $action, array $match, array $needs): array
    {
        $response = $test->get($page);
        Assert::assertSame(200, $response->getStatusCode(), "Halaman {$page}: HTTP {$response->getStatusCode()} ".($response->exception?->getMessage() ?? ''));
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $found = [];
        $fallback = null;

        foreach ($xpath->query('//form') as $form) {
            $path = parse_url($form->getAttribute('action'), PHP_URL_PATH) ?? '';
            $found[] = $path;

            if ($path !== $action || strtoupper($form->getAttribute('method')) === 'GET') {
                continue;
            }

            [$data, $controls] = self::controls($xpath, $form);

            foreach ($match as $name => $value) {
                if ((string) ($data[$name] ?? '') !== (string) $value) {
                    continue 2;
                }
            }

            $candidate = [$data, $controls, strtoupper((string) ($data['_method'] ?? 'POST'))];

            // Beberapa formulir bisa ber-action sama: dahulukan yang memuat semua isian yang akan diisi.
            if (array_diff($needs, array_keys($controls)) === []) {
                return $candidate;
            }

            $fallback ??= $candidate;
        }

        if ($fallback !== null) {
            return $fallback;
        }

        Assert::fail("Formulir ke {$action} tidak ada di {$page}. Formulir yang ada: ".implode(', ', array_unique($found)));
    }

    /** @return array{0: array<string, mixed>, 1: array<string, array{required: bool, minlength: int}>} */
    private static function controls(DOMXPath $xpath, DOMElement $form): array
    {
        $data = [];
        $controls = [];

        foreach ($xpath->query('.//input|.//select|.//textarea|.//button[@name]', $form) as $element) {
            $raw = $element->getAttribute('name');

            if ($raw === '' || $element->hasAttribute('disabled')) {
                continue;
            }

            $name = preg_replace('/\[.*$/', '', $raw);
            $list = str_ends_with($raw, '[]');
            $controls[$name] ??= ['required' => false, 'minlength' => 0];
            $controls[$name]['required'] = $controls[$name]['required'] || ($element->hasAttribute('required') && ! in_array($element->getAttribute('type'), ['checkbox', 'radio'], true));
            $controls[$name]['minlength'] = max($controls[$name]['minlength'], (int) $element->getAttribute('minlength'));
            $type = strtolower($element->getAttribute('type'));

            if ($element->tagName === 'button' || in_array($type, ['submit', 'button', 'file', 'image', 'reset'], true) || (in_array($type, ['checkbox', 'radio'], true) && ! $element->hasAttribute('checked'))) {
                continue;
            }

            if ($element->tagName === 'select') {
                $option = $xpath->query('.//option[@selected]', $element)->item(0) ?? ($element->hasAttribute('multiple') ? null : $xpath->query('.//option', $element)->item(0));

                if ($option === null) {
                    continue;
                }

                $value = $option->hasAttribute('value') ? $option->getAttribute('value') : trim($option->textContent);
            } else {
                $value = $element->tagName === 'textarea' ? $element->textContent : $element->getAttribute('value');
            }

            if (preg_match('/^([^\[]+)\[([^\]]+)\]$/', $raw, $nested)) {
                $data[$nested[1]][$nested[2]] = $value;
            } elseif ($list) {
                $data[$name][] = $value;
            } else {
                $data[$name] = $value;
            }
        }

        return [$data, $controls];
    }
}
