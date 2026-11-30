<?php

use App\Modules\Performance\Models\PrivateNote;
use App\Modules\Performance\ReviewAccess;
use App\Support\Audit\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures;
use Tests\Support\PerformanceFixtures as P;

/* PER-002 feedback terpisah dari catatan privat reviewer (BR-PER); catatan dan bukti hanya untuk penulisnya dan penyetuju. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::worker();
    $this->review = P::create([P::finalKpi($this->me)]);
    P::submit($this->review);
});

afterEach(fn () => Carbon::setTestNow());

function perNotes($user, $review): array
{
    return app(ReviewAccess::class)->visibleNotes($user, $review->fresh(), $review->fresh()->current())->pluck('note')->all();
}

it('keeps each private note to its author and the approver', function () {
    $a = P::supervisor();
    $b = P::supervisor();
    P::assess($this->review, ['private_note' => 'Rahasia A'], false, $a);
    P::assess($this->review, ['private_note' => 'Rahasia B'], false, $b);

    expect(perNotes($a, $this->review))->toBe(['Rahasia A'])->and(perNotes($b, $this->review))->toBe(['Rahasia B'])->and(perNotes(P::viewer(), $this->review))->toBe([])
        ->and(perNotes(P::admin(), $this->review))->toBe([])->and(perNotes(P::hr(), $this->review))->toBe(['Rahasia A', 'Rahasia B'])->and(PrivateNote::count())->toBe(2);

    P::assess($this->review, ['private_note' => ''], false, $a); // mengosongkan milik sendiri tidak menyentuh milik orang lain
    expect(perNotes(P::hr(), $this->review))->toBe(['Rahasia B']);
});

it('stores evidence privately for its uploader and the approver, and never logs the content', function () {
    $reviewer = P::supervisor();
    P::assess($this->review, ['evidence' => AttendanceFixtures::selfie(), 'private_note' => 'Jangan tercatat'], true, $reviewer);
    $version = $this->review->fresh()->current();
    $access = app(ReviewAccess::class);

    Storage::disk('performance')->assertExists($version->evidence_path);
    expect($access->seesEvidence($reviewer, $this->review, $version))->toBeTrue()->and($access->seesEvidence(P::hr(), $this->review, $version))->toBeTrue()
        ->and($access->seesEvidence(P::viewer(), $this->review, $version))->toBeFalse()->and($access->seesEvidence(P::supervisor(), $this->review, $version))->toBeFalse()
        ->and(AuditLog::where('action', 'like', 'performance.%')->get()->toJson())->not->toContain('Jangan tercatat')->not->toContain('Pertahankan pelayanan');
});

it('rejects a file that is not a photo or PDF and leaves nothing behind', function () {
    $file = UploadedFile::fake()->createWithContent('virus.pdf', 'MZ bukan pdf');

    expect(fn () => P::assess($this->review, ['evidence' => $file]))->toThrow(ValidationException::class)
        ->and($this->review->fresh()->current()->manual_score)->toBeNull()->and(Storage::disk('performance')->allFiles())->toBe([]);
});
