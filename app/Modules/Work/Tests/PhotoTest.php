<?php

use App\Modules\Work\Actions\RemoveWorkPhotos;
use App\Modules\Work\Models\WorkReportPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AttendanceFixtures;
use Tests\Support\WorkFixtures as F;

/* WRK-002 dan UX-03: beberapa foto privat; berkas salah ditolak tanpa membatalkan yang lain; unggah ulang tidak menggandakan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
    $this->report = F::save($this->me)['report'];
});

afterEach(fn () => Carbon::setTestNow());

it('keeps the good photos when one file fails, and retries without duplicates (UX-03)', function () {
    $bad = UploadedFile::fake()->createWithContent('rusak.jpg', 'bukan gambar');
    $first = F::photos($this->me, $this->report, [F::photo(40), $bad, F::photo(41)]);

    expect($first['added'])->toBe(2)->and($first['failed'])->toHaveCount(1)->and($first['failed'][0])->toContain('rusak.jpg')->and(WorkReportPhoto::count())->toBe(2)
        ->and($first['report']->getAttribute('status'))->toBe('draft');

    $retry = F::photos($this->me, $this->report, [F::photo(40), F::photo(42)]);
    expect($retry['added'])->toBe(1)->and($retry['failed'])->toBe([])->and(WorkReportPhoto::count())->toBe(3)->and(Storage::disk('work')->allFiles())->toHaveCount(3);
    expect(F::photos($this->me, $this->report, [F::photo(43)])['failed'])->toHaveCount(1); // penuh
});

it('refuses files above the configured size', function () {
    AttendanceFixtures::parameter('wrk.photo_max_kb', 100);
    $big = F::photo(40)->size(200);

    expect(F::photos($this->me, $this->report, [$big])['failed'])->toHaveCount(1)->and(WorkReportPhoto::count())->toBe(0);
});

it('removes a photo from the draft', function () {
    F::photos($this->me, $this->report, [F::photo(40), F::photo(41)]);
    app(RemoveWorkPhotos::class)->handle($this->me['user'], $this->report->fresh(), [WorkReportPhoto::first()->id], 'rm-1');

    expect(WorkReportPhoto::count())->toBe(1);
});
