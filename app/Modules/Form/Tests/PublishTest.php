<?php

use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\RemoveFormField;
use App\Modules\Form\Actions\RetireFormTemplate;
use App\Modules\Form\Actions\SaveFormDraft;
use App\Modules\Form\Actions\SaveFormField;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\FormFixtures as F;
use Tests\Support\OrgFixtures;
use Tests\Support\ProjectFixtures;
use Tests\Support\ShiftFixtures as S;

/*
| FRM-004 dan WF-FRM: Draft -> Published -> Retired. Versi terbit tidak diubah di tempat; perubahan = versi baru bertanggal efektif.
| EX-FRM dan UAT-FRM di tingkat definisi: field yang dihapus pada v2 tetap ada pada v1.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function pubErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('publishes with its own permission, from today on, only when there is at least one field', function () {
    $template = F::template();
    expect(pubErrors(fn () => F::publish($template)))->toHaveKey('fields');
    F::field($template);

    expect(fn () => F::publish($template, null, F::admin()))->toThrow(AuthorizationException::class)
        ->and(pubErrors(fn () => F::publish($template, S::day(-1))))->toHaveKey('effective_from')
        ->and(pubErrors(fn () => app(PublishFormVersion::class)->handle(F::publisher(), F::draft($template), ['effective_from' => S::day(), 'note' => ''], 'p0')))->toHaveKey('reason');

    // Tanpa wajib orang kedua: penerbit boleh juga penyusunnya (keputusan pemilik proyek 2026-11-29).
    $both = OrgFixtures::user(['FRM.view', 'FRM.configure', 'FRM.publish']);
    F::field($template, ['label' => 'Dua'], $both);
    $version = F::publish($template, null, $both);

    expect($version->status)->toBe('published')->and($version->published_by)->toBe($both->id)->and($template->fresh()->status)->toBe('published')->and($template->fresh()->draft())->toBeNull()
        ->and(AuditLog::where('action', 'form.version.published')->sole()->critical)->toBeTrue();
});

it('never changes a published version or its fields', function () {
    $template = F::published([['label' => 'Catatan'], ['type' => 'number', 'label' => 'Jumlah']]);
    $version = $template->versions()->sole();
    $field = $version->fields->first();

    expect(fn () => $version->update(['name' => 'Diubah']))->toThrow(RecordLockedException::class)
        ->and(fn () => $field->update(['label' => 'Diubah']))->toThrow(RecordLockedException::class)
        ->and(fn () => $field->delete())->toThrow(RecordLockedException::class)
        ->and(pubErrors(fn () => app(SaveFormField::class)->handle(F::admin(), $version, null, ['type' => 'text', 'label' => 'Baru'], 's1')))->toHaveKey('version')
        ->and(pubErrors(fn () => app(RemoveFormField::class)->handle(F::admin(), $field, 'r1')))->toHaveKey('version')
        ->and(pubErrors(fn () => app(SaveFormDraft::class)->handle(F::admin(), $version, ['name' => 'X'], 'n1')))->toHaveKey('version')
        ->and($version->fresh()->fields->pluck('label')->all())->toBe(['Catatan', 'Jumlah']);
});

it('keeps version one readable after version two drops a field (UAT-FRM, EX-FRM)', function () {
    $template = F::published([['label' => 'Catatan'], ['type' => 'number', 'label' => 'Jumlah']]);
    $one = $template->versions()->sole();

    $draft = F::newDraft($template);
    expect($draft->version)->toBe(2)->and($draft->fields->pluck('key')->all())->toBe(['catatan', 'jumlah']);
    app(RemoveFormField::class)->handle(F::admin(), $draft->fields->firstWhere('key', 'jumlah'), 'r1');
    // Label sama pada field baru mendapat kunci baru: nilai lama tidak tertukar.
    expect(F::field($template, ['type' => 'text', 'label' => 'Jumlah'])->key)->toBe('jumlah_2');
    F::publish($template, S::day(5));

    expect($one->fresh()->fields->pluck('key')->all())->toBe(['catatan', 'jumlah'])->and($one->fresh()->status)->toBe('published')
        ->and($template->fresh()->versionOn(S::day())->version)->toBe(1)->and($template->fresh()->versionOn(S::day(4))->version)->toBe(1)->and($template->fresh()->versionOn(S::day(5))->version)->toBe(2)
        ->and($template->fresh()->versionOn(S::day(-1)))->toBeNull();
});

it('does not let a published field change its type under the same key', function () {
    $template = F::published([['type' => 'number', 'label' => 'Jumlah']]);
    $draft = F::newDraft($template);
    $field = $draft->fields->first();

    expect(pubErrors(fn () => app(SaveFormField::class)->handle(F::admin(), $draft, $field, ['type' => 'text', 'label' => 'Jumlah'], 't1')))->toHaveKey('type');
    app(SaveFormField::class)->handle(F::admin(), $draft->fresh(), $field, ['type' => 'number', 'label' => 'Jumlah unit', 'max' => '10'], 't2');
    expect($field->fresh()->label)->toBe('Jumlah unit');
});

it('does not publish a version that starts before an already published one', function () {
    $template = F::published();
    F::newDraft($template);
    F::publish($template, S::day(10));
    F::newDraft($template);

    expect(pubErrors(fn () => F::publish($template, S::day(9))))->toHaveKey('effective_from');
    F::publish($template, S::day(10)); // tanggal sama: versi lebih baru berlaku
    expect($template->fresh()->versionOn(S::day(10))->version)->toBe(3);
});

it('retires a template with a reason, ending new drafts and assignments but keeping history', function () {
    $template = F::published();
    $draft = F::newDraft($template);
    $publisher = F::publisher();

    expect(pubErrors(fn () => app(RetireFormTemplate::class)->handle($publisher, $template->fresh(), ' ', 'q0')))->toHaveKey('reason')
        ->and(fn () => app(RetireFormTemplate::class)->handle(F::admin(), $template->fresh(), 'Tidak dipakai', 'q1'))->toThrow(AuthorizationException::class);
    app(RetireFormTemplate::class)->handle($publisher, $template->fresh(), 'Diganti', 'q2');

    expect($template->fresh()->status)->toBe('retired')->and($draft->fresh()->status)->toBe('discarded')->and(pubErrors(fn () => F::newDraft($template)))->toHaveKey('template')
        ->and(pubErrors(fn () => F::assign($template, 'service', ProjectFixtures::service())))->toHaveKey('template')
        ->and($template->versions()->where('status', 'published')->sole()->fields)->toHaveCount(1)->and(AuditLog::where('action', 'form.template.retired')->count())->toBe(1);
});
