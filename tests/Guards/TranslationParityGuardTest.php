<?php

use Tests\Support\TranslationParity;

/*
| GUARD 7 — Paritas terjemahan: setiap kunci di id ada di en dan sebaliknya, tidak
| ada kunci kosong. Berlaku untuk lang/ aplikasi dan app/Modules/<Modul>/lang.
|
| PERLU DIPERLUAS: tidak perlu; modul baru otomatis ikut terperiksa lewat glob.
| Terjemahan en untuk Employee/Career boleh menyusul, tetapi kuncinya harus ada.
*/

it('has parity between id and en in the application lang folder', function () {
    expect(TranslationParity::problems(lang_path()))->toBe([]);
});

it('has parity between id and en in every module lang folder', function () {
    $problems = [];

    foreach (glob(app_path('Modules/*/lang'), GLOB_ONLYDIR) ?: [] as $root) {
        array_push($problems, ...TranslationParity::problems($root));
    }

    expect($problems)->toBe([]);
});

it('detects missing, extra, and empty keys (the guard itself works)', function () {
    $root = sys_get_temp_dir().'/parity-'.bin2hex(random_bytes(4));
    mkdir("{$root}/id", 0777, true);
    mkdir("{$root}/en", 0777, true);

    file_put_contents("{$root}/id/x.php", "<?php return ['a' => 'A', 'b' => ['c' => 'C'], 'only_id' => 'ID'];");
    file_put_contents("{$root}/en/x.php", "<?php return ['a' => '', 'b' => ['c' => 'C'], 'only_en' => 'EN'];");
    file_put_contents("{$root}/id/y.php", '<?php return [];');

    $problems = TranslationParity::problems($root);

    expect($problems)->toContain("x.php: kunci 'only_id' ada di id, tidak ada di en")
        ->toContain("x.php: kunci 'only_en' ada di en, tidak ada di id")
        ->toContain("x.php: kunci 'a' kosong di en")
        ->toContain('y.php: file ada di id tetapi tidak di en');

    array_map('unlink', glob("{$root}/*/*.php"));
    rmdir("{$root}/id");
    rmdir("{$root}/en");
    rmdir($root);
});

it('requires both languages to exist', function () {
    $root = sys_get_temp_dir().'/parity-'.bin2hex(random_bytes(4));
    mkdir("{$root}/id", 0777, true);

    expect(TranslationParity::problems($root))->toBe(["{$root}: bahasa en tidak ada"]);

    rmdir("{$root}/id");
    rmdir($root);
});
