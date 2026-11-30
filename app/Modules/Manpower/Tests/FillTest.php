<?php

use App\Models\User;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\Actions\CancelManpowerRequest;
use App\Modules\Manpower\Actions\CreateReplacement;
use App\Modules\Manpower\Actions\LinkFill;
use App\Modules\Manpower\Actions\UnlinkFill;
use App\Modules\Manpower\FillReader;
use App\Modules\Manpower\FulfillmentReader;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\OrgFixtures;

/*
| Penautan penempatan ke permintaan (terisi sebagian / terisi) dan MAN-004 penggantian tanpa menghitung ganda.
| "Terisi" hanya penempatan yang berjalan, per karyawan unik; satu penempatan hanya untuk satu permintaan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

function manLink(ManpowerRequest $request, $assignment, $actor = null): ?ManpowerFill
{
    return app(LinkFill::class)->handle($actor ?? F::manager(), $request->fresh(), $assignment->id, 'ln-'.uniqid());
}

/** @return array{status: string, filled: int, required: int} */
function manProgress(ManpowerRequest $request): array
{
    $p = app(FillReader::class)->progress($request->fresh());

    return ['status' => $p['status'], 'filled' => $p['filled'], 'required' => $p['required']];
}

function manFails(Closure $attempt): bool
{
    try {
        $attempt();
    } catch (ValidationException) {
        return true;
    }

    return false;
}

function manReplace(ManpowerRequest $parent, $assignment, array $data = [], $actor = null): ?ManpowerRequest
{
    return app(CreateReplacement::class)->handle($actor ?? F::manager(), $parent->fresh(), $assignment->id,
        $data + ['target_date' => $assignment->fresh()->end_date->copy()->addDay()->toDateString(), 'reason' => 'Mengundurkan diri'], 'rp-'.uniqid());
}

describe('filling', function () {
    it('moves from approved to partially filled to filled, counting only current placements', function () {
        $slot = F::slot(10);
        $request = F::approved($slot, ['target_date' => AssignmentFixtures::day()]);
        [$one, $two] = F::fill($slot, 2);
        $later = F::fill($slot, 1, ['start_date' => AssignmentFixtures::day(5)])[0];

        expect(manProgress($request))->toBe(['status' => 'approved', 'filled' => 0, 'required' => 2]);
        manLink($request, $one);
        expect(manProgress($request))->toBe(['status' => 'partial', 'filled' => 1, 'required' => 2]);
        manLink($request, $later);
        expect(manProgress($request))->toBe(['status' => 'partial', 'filled' => 1, 'required' => 2]) // belum mulai
            ->and(manFails(fn () => manLink($request, $two)))->toBeTrue(); // kursi sudah dipesan

        Carbon::setTestNow('2026-11-07 03:00:00');
        expect(manProgress($request))->toBe(['status' => 'filled', 'filled' => 2, 'required' => 2]);
    });

    it('links one assignment to one request only, and can be undone', function () {
        $slot = F::slot(10);
        $first = F::approved($slot, ['target_date' => AssignmentFixtures::day()]);
        $second = F::approved($slot, ['target_date' => AssignmentFixtures::day()]);
        $row = F::fill($slot, 1)[0];

        $link = manLink($first, $row);
        expect(manFails(fn () => manLink($first, $row)))->toBeTrue()->and(manFails(fn () => manLink($second, $row)))->toBeTrue();

        app(UnlinkFill::class)->handle(F::manager(), $link, 'Salah tautan', 'u1');
        expect($link->fresh()->unlinked_at)->not->toBeNull()->and(manLink($second, $row)->exists)->toBeTrue()->and(ManpowerFill::count())->toBe(2);
    });

    it('refuses placements that do not match the request', function () {
        $slot = F::slot(10);
        $request = F::approved($slot, ['target_date' => AssignmentFixtures::day(10)]);
        $elsewhere = F::fill(F::slot(10), 1)[0];
        $short = F::fill($slot, 1, ['end_date' => AssignmentFixtures::day(5)])[0];
        $cancelled = F::fill($slot, 1, ['start_date' => AssignmentFixtures::day(10)])[0];
        $cancelled->update(['cancelled_at' => now()]);
        $draft = F::draft($slot);

        expect(manFails(fn () => manLink($request, $elsewhere)))->toBeTrue()->and(manFails(fn () => manLink($request, $short)))->toBeTrue()
            ->and(manFails(fn () => manLink($request, $cancelled)))->toBeTrue()->and(manFails(fn () => manLink($draft, F::fill($slot, 1)[0])))->toBeTrue()->and(ManpowerFill::count())->toBe(0);
    });

    it('needs permission on the request and sight of the placement', function () {
        $slot = F::slot(10);
        $request = F::approved($slot, ['target_date' => AssignmentFixtures::day()]);
        $row = F::fill($slot, 1)[0];
        $blind = OrgFixtures::user(['MAN.view', 'MAN.manage']);

        expect(fn () => manLink($request, $row, F::viewer()))->toThrow(AuthorizationException::class)
            ->and(fn () => manLink($request, $row, F::manager([['project', 999999]])))->toThrow(AuthorizationException::class)
            ->and(manFails(fn () => manLink($request, $row, $blind)))->toBeTrue()->and(ManpowerFill::count())->toBe(0);
    });
});

describe('replacement (MAN-004)', function () {
    /** @return array{0: ManpowerRequest, 1: Assignment, 2: array} permintaan 2 kursi terisi, penempatan pertama diakhiri hari ke-5 */
    function manResigned(): array
    {
        $slot = F::slot(2);
        $parent = F::approved($slot, ['target_date' => AssignmentFixtures::day()]);
        [$one, $two] = F::fill($slot, 2);
        manLink($parent, $one);
        manLink($parent, $two);
        app(ChangeAssignmentEnd::class)->handle(AssignmentFixtures::manager(), $one, AssignmentFixtures::day(5), 'Resign', 'end-'.uniqid());

        return [$parent, $one->fresh(), $slot];
    }

    it('moves the seat to a linked replacement request so it is not counted twice', function () {
        [$parent, $gone, $slot] = manResigned();
        Carbon::setTestNow('2026-11-10 03:00:00');
        expect(manProgress($parent))->toBe(['status' => 'partial', 'filled' => 1, 'required' => 2])
            ->and(app(FillReader::class)->needingReplacement($parent)->pluck('id')->all())->toBe([$gone->id]);

        $replacement = manReplace($parent, $gone, ['target_date' => AssignmentFixtures::day()]);

        expect($replacement->type)->toBe('replacement')->and($replacement->parent_request_id)->toBe($parent->id)->and($replacement->replaced_assignment_id)->toBe($gone->id)
            ->and($replacement->quantity)->toBe(1)->and($replacement->status)->toBe('draft')
            ->and(manProgress($parent))->toBe(['status' => 'filled', 'filled' => 1, 'required' => 1])
            ->and(app(FillReader::class)->needingReplacement($parent->fresh()))->toHaveCount(0);

        $creator = User::find($replacement->created_by);
        app(ApprovalEngine::class)->decide(F::submit($replacement, $creator), F::reviewer(), 'approve', null, 'ar1');
        $line = app(FulfillmentReader::class)->lines($slot['project'], AssignmentFixtures::day())->first();
        expect($line['shortage'])->toBe(1)->and($line['requested'])->toBe(1);
    });

    it('does not count the departing person twice before they leave', function () {
        [$parent, $gone] = manResigned();

        manReplace($parent, $gone);

        expect(manProgress($parent))->toBe(['status' => 'filled', 'filled' => 1, 'required' => 1]);
    });

    it('allows one open replacement per placement, and gives the seat back when it is cancelled', function () {
        [$parent, $gone] = manResigned();
        $replacement = manReplace($parent, $gone);

        expect(manFails(fn () => manReplace($parent, $gone)))->toBeTrue();
        app(CancelManpowerRequest::class)->handle(F::manager(), $replacement, 'Batal', 'c1');
        expect(manProgress($parent)['required'])->toBe(2)->and(manReplace($parent, $gone)->exists)->toBeTrue();
    });

    it('requires a linked placement, a date after it ends, a reason, and permission', function () {
        [$parent, $gone, $slot] = manResigned();
        $unlinked = F::fill($slot, 1)[0];

        expect(manFails(fn () => manReplace($parent, $unlinked)))->toBeTrue()
            ->and(manFails(fn () => manReplace($parent, $gone, ['target_date' => $gone->end_date->toDateString()])))->toBeTrue()
            ->and(manFails(fn () => manReplace($parent, $gone, ['reason' => ''])))->toBeTrue()
            ->and(fn () => manReplace($parent, $gone, [], F::viewer()))->toThrow(AuthorizationException::class)
            ->and(ManpowerRequest::count())->toBe(1);
    });
});
