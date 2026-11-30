<?php

use App\Modules\Form\Actions\DiscardFormDraft;
use App\Modules\Form\Actions\MoveFormField;
use App\Modules\Form\Actions\RemoveFormField;
use App\Modules\Form\Actions\SaveFormDraft;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\FormFixtures as F;

/*
| FRM-001 field builder (teks, angka, pilihan, checklist, tanggal, foto) dan aturan definisinya (BR-FRM): tipe, wajib, batas, versi.
| Satu draf per template; kunci field tetap antar versi.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function frmErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates a template with a first draft, a unique code, and an audit entry', function () {
    $template = F::template(['code' => 'lap-spg', 'name' => 'Laporan SPG', 'description' => 'Penjualan harian']);

    expect($template->code)->toBe('LAP-SPG')->and($template->status)->toBe('draft')->and($template->draft()->version)->toBe(1)->and($template->draft()->name)->toBe('Laporan SPG')
        ->and(AuditLog::where('action', 'form.template.created')->count())->toBe(1)
        ->and(frmErrors(fn () => F::template(['code' => 'LAP-SPG'])))->toHaveKey('code')
        ->and(frmErrors(fn () => F::template(['code' => 'x'])))->toHaveKey('code')
        ->and(frmErrors(fn () => F::template(['name' => ' '])))->toHaveKey('name')
        ->and(FormTemplate::count())->toBe(1);
});

it('needs a company-wide configure permission', function () {
    $slot = AssignmentFixtures::slot();

    expect(fn () => F::template([], F::admin([['project', $slot['project']->id]])))->toThrow(AuthorizationException::class)
        ->and(fn () => F::template([], F::viewer()))->toThrow(AuthorizationException::class)->and(FormTemplate::count())->toBe(0);
});

it('adds every field type with its own limits', function () {
    $template = F::template();

    F::field($template, ['type' => 'text', 'label' => 'Catatan', 'required' => true, 'max_length' => 200, 'help' => 'Isi singkat']);
    F::field($template, ['type' => 'number', 'label' => 'Unit terjual', 'min' => '0', 'max' => '500,5']);
    F::field($template, ['type' => 'choice', 'label' => 'Kondisi area', 'options' => "Bersih\nPerlu tindakan"]);
    F::field($template, ['type' => 'checklist', 'label' => 'Tugas', 'options' => "Lantai\nToilet\n\n", 'required' => true]);
    F::field($template, ['type' => 'date', 'label' => 'Tanggal kunjungan']);
    F::field($template, ['type' => 'photo', 'label' => 'Foto bukti', 'required' => true, 'max_photos' => 3]);

    $fields = F::draft($template)->fields;
    expect($fields->pluck('type')->map->value->all())->toBe(['text', 'number', 'choice', 'checklist', 'date', 'photo'])->and($fields->pluck('position')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($fields[0]->max_length)->toBe(200)->and((float) $fields[1]->max_value)->toBe(500.5)->and($fields[2]->options)->toBe([['key' => 'bersih', 'label' => 'Bersih'], ['key' => 'perlu_tindakan', 'label' => 'Perlu tindakan']])
        ->and(count($fields[3]->options))->toBe(2)->and($fields[5]->min_photos)->toBe(1)->and($fields[5]->max_photos)->toBe(3)->and($fields[1]->key)->toBe('unit_terjual');
});

it('refuses invalid field definitions', function (array $data, string $error) {
    $template = F::template();

    expect(frmErrors(fn () => F::field($template, $data)))->toHaveKey($error)->and(F::draft($template)->fields)->toHaveCount(0);
})->with([
    'unknown type' => [['type' => 'signature'], 'type'],
    'blank label' => [['label' => '  '], 'label'],
    'text length too large' => [['type' => 'text', 'max_length' => 5000], 'max_length'],
    'min above max' => [['type' => 'number', 'min' => '10', 'max' => '5'], 'max'],
    'min not a number' => [['type' => 'number', 'min' => 'abc'], 'min'],
    'choice with one option' => [['type' => 'choice', 'options' => 'Ya'], 'options'],
    'checklist without option' => [['type' => 'checklist', 'options' => " \n "], 'options'],
    'repeated option' => [['type' => 'choice', 'options' => "Ya\nya"], 'options'],
    'photo count above the cap' => [['type' => 'photo', 'max_photos' => 11], 'max_photos'],
    'photo minimum above maximum' => [['type' => 'photo', 'required' => true, 'min_photos' => 4, 'max_photos' => 2], 'min_photos'],
    'optional photo with a minimum' => [['type' => 'photo', 'required' => false, 'min_photos' => 1, 'max_photos' => 2], 'min_photos'],
]);

it('edits, reorders, and removes fields in the draft only', function () {
    $template = F::template();
    $first = F::field($template, ['label' => 'Satu']);
    $second = F::field($template, ['label' => 'Dua']);
    $actor = F::admin();

    app(SaveFormField::class)->handle($actor, F::draft($template), $first, ['type' => 'number', 'label' => 'Satu angka', 'required' => true], 'e1');
    app(MoveFormField::class)->handle($actor, $second, 'up', 'm1');
    expect(F::draft($template)->fields->pluck('label')->all())->toBe(['Dua', 'Satu angka'])->and($first->fresh()->key)->toBe('satu')->and($first->fresh()->type->value)->toBe('number');

    app(RemoveFormField::class)->handle($actor, $second, 'r1');
    expect(F::draft($template)->fields->pluck('label', 'position')->all())->toBe([1 => 'Satu angka']);
});

it('renames the draft and discards it without deleting history', function () {
    $template = F::template(['name' => 'Nama Awal']);
    $draft = F::draft($template);
    app(SaveFormDraft::class)->handle(F::admin(), $draft, ['name' => 'Nama Baru', 'description' => 'Ringkas'], 'n1');
    expect(F::draft($template)->name)->toBe('Nama Baru');

    app(DiscardFormDraft::class)->handle(F::admin(), F::draft($template), 'Salah buat', 'x1');
    expect($template->fresh()->draft())->toBeNull()->and($draft->fresh()->status)->toBe('discarded')->and(F::newDraft($template)->version)->toBe(2);
});

it('keeps exactly one draft per template', function () {
    $template = F::template();

    expect(frmErrors(fn () => F::newDraft($template)))->toHaveKey('template')->and($template->versions()->count())->toBe(1);
});
