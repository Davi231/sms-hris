<?php

use App\Modules\Form\AnswerValidator;
use Illuminate\Support\Carbon;
use Tests\Support\FormFixtures as F;

/*
| FRM-002: wajib, rentang angka, dan jumlah foto diperiksa terhadap definisi versi. Draf hanya memeriksa isian yang ada; kirim memeriksa
| kelengkapan (dipakai WRK).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->template = F::published([
        ['type' => 'text', 'label' => 'Catatan', 'required' => true, 'max_length' => 10],
        ['type' => 'number', 'label' => 'Unit', 'required' => true, 'min' => '1', 'max' => '100'],
        ['type' => 'choice', 'label' => 'Kondisi', 'options' => "Baik\nRusak"],
        ['type' => 'checklist', 'label' => 'Tugas', 'required' => true, 'options' => "Lantai\nToilet"],
        ['type' => 'date', 'label' => 'Tanggal'],
        ['type' => 'photo', 'label' => 'Foto', 'required' => true, 'min_photos' => 2, 'max_photos' => 3],
    ]);
    $this->fields = $this->template->versions()->sole()->fields;
});

afterEach(fn () => Carbon::setTestNow());

it('accepts a complete answer set and normalises values, ignoring unknown keys', function () {
    $result = app(AnswerValidator::class)->validate($this->fields, ['catatan' => '  Aman ', 'unit' => '12,5', 'kondisi' => 'baik', 'tugas' => ['toilet', 'lantai'], 'tanggal' => '2026-11-02', 'lain' => 'x'], ['foto' => 2], true);

    expect($result['errors'])->toBe([])->and($result['values'])->toBe(['catatan' => 'Aman', 'unit' => 12.5, 'kondisi' => 'baik', 'tugas' => ['lantai', 'toilet'], 'tanggal' => '2026-11-02']);
});

it('requires required fields and enough photos only when submitting', function () {
    $draft = app(AnswerValidator::class)->validate($this->fields, [], [], false);
    $submit = app(AnswerValidator::class)->validate($this->fields, [], [], true);

    expect($draft['errors'])->toBe([])->and(array_keys($submit['errors']))->toBe(['catatan', 'unit', 'tugas', 'foto']);
});

it('refuses values outside the definition, even in a draft', function (array $answers, array $photos, string $key) {
    $result = app(AnswerValidator::class)->validate($this->fields, $answers, $photos, false);

    expect(array_keys($result['errors']))->toBe([$key])->and($result['values'])->not->toHaveKey($key);
})->with([
    'text too long' => [['catatan' => 'sebelas huruf'], [], 'catatan'],
    'not a number' => [['unit' => 'dua'], [], 'unit'],
    'below minimum' => [['unit' => '0'], [], 'unit'],
    'above maximum' => [['unit' => '101'], [], 'unit'],
    'unknown option' => [['kondisi' => 'sedang'], [], 'kondisi'],
    'unknown checklist item' => [['tugas' => ['lantai', 'atap']], [], 'tugas'],
    'checklist not a list' => [['tugas' => 'lantai'], [], 'tugas'],
    'impossible date' => [['tanggal' => '2026-02-30'], [], 'tanggal'],
    'too many photos' => [[], ['foto' => 4], 'foto'],
    'array where text expected' => [['catatan' => ['a']], [], 'catatan'],
]);

it('refuses a submission without the required photos (laporan tanpa foto wajib ditolak)', function () {
    $answers = ['catatan' => 'Aman', 'unit' => '2', 'tugas' => ['lantai']];

    expect(array_keys(app(AnswerValidator::class)->validate($this->fields, $answers, ['foto' => 1], true)['errors']))->toBe(['foto'])
        ->and(app(AnswerValidator::class)->validate($this->fields, $answers, ['foto' => 2], true)['errors'])->toBe([]);
});
