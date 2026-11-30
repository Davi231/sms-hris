<?php

use App\Models\User;
use App\Modules\Config\Actions\PublishParameter;
use App\Modules\Config\Actions\ReturnParameter;
use App\Modules\Config\Actions\RollbackParameter;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Actions\ValidateParameter;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Modules\Config\ParameterStates;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;

/*
| CFG: Draft -> Validated -> Approved -> Effective -> Retired. Validasi tipe/rentang/konflik, persetujuan orang kedua
| untuk parameter kritis, rollback lewat versi baru, dan histori yang tidak berubah (UAT-CFG).
*/

const CRIT = 'auth.login.max_attempts'; // kritis (default 5, rentang 1..50)
const NONCRIT = 'ntf.retry.max_attempts'; // tidak kritis (default 3, rentang 1..10)

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function cfgActor(array $permissions = ['CFG.configure']): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('cfg-'.$user->id, $permissions));

    return $user;
}

function tomorrow(): string
{
    return BusinessDate::now()->addDay()->toDateString();
}

function draftOf(User $maker, string $key = CRIT, mixed $value = 7, ?string $from = null, ?string $idem = null): SystemParameter
{
    return app(SaveParameterDraft::class)->handle($maker, $key, $value, $from ?? tomorrow(), 'alasan uji', $idem ?? 'k-'.uniqid());
}

function validated(User $maker, string $key = CRIT, mixed $value = 7, ?string $from = null): SystemParameter
{
    $row = draftOf($maker, $key, $value, $from);

    return app(ValidateParameter::class)->handle($maker, $row, 'v-'.uniqid());
}

function published(User $maker, User $approver, string $key = CRIT, mixed $value = 7, ?string $from = null): SystemParameter
{
    return app(PublishParameter::class)->handle($approver, validated($maker, $key, $value, $from), 'p-'.uniqid());
}

describe('draft', function () {
    it('saves a draft version that has no effect until approved, casting the raw input by type', function () {
        $maker = cfgActor();

        $row = draftOf($maker, CRIT, '7');

        expect($row->status)->toBe('draft')->and($row->version)->toBe(1)->and($row->value)->toBe(7)->and($row->last_edited_by)->toBe($maker->id)
            ->and(app(Parameters::class)->get(CRIT, BusinessDate::now()->addYear()))->toBe(5);
        expect(AuditLog::where('action', 'config.draft.saved')->sole()->critical)->toBeTrue();
    });

    it('rejects a value that cannot be cast to the parameter type', function () {
        $maker = cfgActor();

        expect(fn () => draftOf($maker, CRIT, 'banyak'))->toThrow(ValidationException::class)
            ->and(fn () => draftOf($maker, 'auth.admin_mfa_required', 'mungkin'))->toThrow(ValidationException::class)
            ->and(SystemParameter::count())->toBe(0);
    });

    it('rejects unknown keys', function () {
        expect(fn () => draftOf(cfgActor(), 'auth.tidak.ada', 1))->toThrow(ValidationException::class);
    });

    it('edits the open version in place (one open version per key) and sends a validated one back to draft', function () {
        $maker = cfgActor();
        $first = validated($maker);

        $second = draftOf($maker, CRIT, 9);

        expect($second->id)->toBe($first->id)->and($second->status)->toBe('draft')->and($second->value)->toBe(9)->and($second->validated_at)->toBeNull()
            ->and(SystemParameter::count())->toBe(1);
    });

    it('keeps parameters independent', function () {
        $maker = cfgActor();
        draftOf($maker, CRIT, 7);
        draftOf($maker, NONCRIT, 4);

        expect(SystemParameter::count())->toBe(2);
    });

    it('requires CFG.configure', function () {
        expect(fn () => draftOf(cfgActor(['CFG.publish', 'CFG.view']), CRIT, 7))->toThrow(AuthorizationException::class)
            ->and(SystemParameter::count())->toBe(0);
    });

    it('runs the effect once for the same idempotency key', function () {
        $maker = cfgActor();
        $first = draftOf($maker, CRIT, 7, null, 'same');
        $second = app(SaveParameterDraft::class)->handle($maker, CRIT, 8, tomorrow(), null, 'same');

        expect($second)->toBeNull()->and(SystemParameter::sole()->value)->toBe(7)->and($first->id)->toBe(SystemParameter::sole()->id);
    });
});

describe('validation', function () {
    it('moves a good draft to validated', function () {
        $maker = cfgActor();
        $row = validated($maker);

        expect($row->status)->toBe('validated')->and($row->validated_by)->toBe($maker->id)->and($row->validated_at)->not->toBeNull();
    });

    it('rejects values out of range and keeps the draft', function (mixed $value) {
        $maker = cfgActor();
        $row = draftOf($maker, CRIT, $value);

        expect(fn () => app(ValidateParameter::class)->handle($maker, $row, 'v1'))->toThrow(ValidationException::class)
            ->and($row->fresh()->status)->toBe('draft');
    })->with([0, 51, -3]);

    it('rejects an effective date in the past', function () {
        $maker = cfgActor();
        $row = draftOf($maker, CRIT, 7, BusinessDate::now()->subDay()->toDateString());

        expect(fn () => app(ValidateParameter::class)->handle($maker, $row, 'v1'))->toThrow(ValidationException::class);
    });

    it('rejects a conflict with an approved version on the same date', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        published($maker, $approver, CRIT, 7, tomorrow());
        $row = draftOf($maker, CRIT, 8, tomorrow());

        expect(fn () => app(ValidateParameter::class)->handle($maker, $row, 'v1'))->toThrow(ValidationException::class)
            ->and($row->fresh()->status)->toBe('draft');
    });

    it('only validates drafts and needs CFG.configure', function () {
        $maker = cfgActor();
        $row = validated($maker);

        expect(fn () => app(ValidateParameter::class)->handle($maker, $row, 'v2'))->toThrow(ValidationException::class)
            ->and(fn () => app(ValidateParameter::class)->handle(cfgActor(['CFG.publish']), draftOf($maker, NONCRIT, 4), 'v3'))->toThrow(AuthorizationException::class);
    });
});

describe('approval and publication', function () {
    it('approves with a second person and takes effect on the effective date without changing history (UAT-CFG)', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);

        $row = published($maker, $approver, CRIT, 7, tomorrow());

        expect($row->status)->toBe('approved')->and($row->approved_by)->toBe($approver->id);
        $parameters = app(Parameters::class);
        expect($parameters->get(CRIT))->toBe(5) // hari ini masih nilai lama
            ->and($parameters->get(CRIT, BusinessDate::now()->addDay()))->toBe(7)
            ->and($parameters->get(CRIT, BusinessDate::now()->subMonth()))->toBe(5) // histori tidak berubah
            ->and($parameters->versionOn(CRIT, BusinessDate::now()->addDay())->id)->toBe($row->id)
            ->and($parameters->versionOn(CRIT))->toBeNull();
    });

    it('refuses self-approval of a critical parameter and changes nothing', function () {
        $both = cfgActor(['CFG.configure', 'CFG.publish']);
        $row = validated($both);

        expect(fn () => app(PublishParameter::class)->handle($both, $row, 'p1'))->toThrow(SelfApprovalException::class)
            ->and($row->fresh()->status)->toBe('validated');
    });

    it('lets the publisher approve a non-critical parameter even if they made it', function () {
        $both = cfgActor(['CFG.configure', 'CFG.publish']);

        $row = app(PublishParameter::class)->handle($both, validated($both, NONCRIT, 4), 'p1');

        expect($row->status)->toBe('approved');
    });

    it('only publishes validated versions and requires CFG.publish', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);

        expect(fn () => app(PublishParameter::class)->handle($approver, draftOf($maker), 'p1'))->toThrow(ValidationException::class)
            ->and(fn () => app(PublishParameter::class)->handle($maker, validated($maker, NONCRIT, 4), 'p2'))->toThrow(AuthorizationException::class);
    });

    it('re-checks the date at approval: a version whose date has passed is refused', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        $row = validated($maker);

        Carbon::setTestNow(now()->addDays(3));

        expect(fn () => app(PublishParameter::class)->handle($approver, $row, 'p1'))->toThrow(ValidationException::class)
            ->and($row->fresh()->status)->toBe('validated');

        Carbon::setTestNow();
    });

    it('runs once for the same idempotency key and audits before/after', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        $row = validated($maker);

        app(PublishParameter::class)->handle($approver, $row, 'same');
        $again = app(PublishParameter::class)->handle($approver, $row->fresh(), 'same');

        $entry = AuditLog::where('action', 'config.approved')->sole();
        expect($again)->toBeNull()->and($entry->critical)->toBeTrue()->and($entry->metadata['before'])->toBe(5)->and($entry->metadata['after'])->toBe(7)->and($entry->metadata['key'])->toBe(CRIT);
    });

    it('returns a validated version to draft with a reason', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        $row = validated($maker);

        expect(fn () => app(ReturnParameter::class)->handle($approver, $row, ' ', 'r0'))->toThrow(ValidationException::class);

        $back = app(ReturnParameter::class)->handle($approver, $row, 'Nilai terlalu tinggi', 'r1');

        expect($back->status)->toBe('draft')->and($back->return_reason)->toBe('Nilai terlalu tinggi')->and($back->validated_at)->toBeNull();
    });
});

describe('rollback and states', function () {
    it('rolls back by creating a NEW draft version carrying the old value; history stays', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        $v1 = published($maker, $approver, CRIT, 7, tomorrow());
        $v2 = published($maker, $approver, CRIT, 9, BusinessDate::now()->addDays(2)->toDateString());

        $rollback = app(RollbackParameter::class)->handle($maker, CRIT, $v1->version, BusinessDate::now()->addDays(3)->toDateString(), 'Kembali ke nilai awal', 'rb1');

        expect($rollback->status)->toBe('draft')->and($rollback->version)->toBe(3)->and($rollback->value)->toBe(7)->and($rollback->source_version)->toBe(1)
            ->and($v2->fresh()->status)->toBe('approved')->and($v2->fresh()->value)->toBe(9);
        expect(app(Parameters::class)->get(CRIT, BusinessDate::now()->addDays(10)))->toBe(9); // belum berlaku sampai disetujui
    });

    it('can only roll back to an approved version and needs CFG.configure', function () {
        $maker = cfgActor();
        $draft = draftOf($maker);

        expect(fn () => app(RollbackParameter::class)->handle($maker, CRIT, $draft->version, null, null, 'rb1'))->toThrow(ValidationException::class)
            ->and(fn () => app(RollbackParameter::class)->handle(cfgActor(['CFG.publish']), CRIT, 1, null, null, 'rb2'))->toThrow(AuthorizationException::class);
    });

    it('derives states: scheduled, effective, retired', function () {
        $maker = cfgActor();
        $approver = cfgActor(['CFG.publish']);
        $old = published($maker, $approver, CRIT, 7, tomorrow());
        $new = published($maker, $approver, CRIT, 9, BusinessDate::now()->addDays(5)->toDateString());
        $draft = draftOf($maker, NONCRIT, 4);

        $rows = SystemParameter::query()->where('key', CRIT)->get();
        $states = fn (string $on) => ParameterStates::for($rows, Carbon::parse($on))->all();

        expect($states(BusinessDate::today()))->toBe([$old->id => 'scheduled', $new->id => 'scheduled'])
            ->and($states(BusinessDate::now()->addDays(2)->toDateString()))->toBe([$old->id => 'effective', $new->id => 'scheduled'])
            ->and($states(BusinessDate::now()->addDays(6)->toDateString()))->toBe([$old->id => 'retired', $new->id => 'effective'])
            ->and(ParameterStates::for(collect([$draft]), now())->all())->toBe([$draft->id => 'draft']);
    });
});

it('turns a draft saved at the same moment into a message instead of a server error', function () {
    $maker = cfgActor();
    $other = cfgActor();
    // Meniru draf orang lain yang masuk tepat sesudah baris parameter dibaca (di MySQL READ COMMITTED tidak ada kunci celah).
    $raced = false;
    DB::listen(function ($query) use (&$raced, $other) {
        // Persis pembacaan di ParameterDrafts::upsertOpen, di dalam transaksi aksi.
        if (! $raced && $query->sql === 'select * from "system_parameters" where "key" = ?') {
            $raced = true;
            SystemParameter::create(['key' => CRIT, 'value' => 9, 'effective_from' => tomorrow(), 'version' => (int) SystemParameter::where('key', CRIT)->max('version') + 1, 'status' => 'draft', 'created_by' => $other->id, 'last_edited_by' => $other->id]);
        }
    });

    expect(fn () => draftOf($maker))->toThrow(ValidationException::class, __('cfg::cfg.errors.open_exists', ['key' => CRIT]))->and($raced)->toBeTrue();
});
