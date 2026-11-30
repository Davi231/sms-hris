<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Tests\Support\Rbac;

/*
| UI-CFG-01 (/settings): daftar dengan penanda DEC, detail dengan riwayat sebelum/sesudah, alur draf -> validasi -> setujui,
| rollback, impor dengan preview.
*/

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function uiUser(array $permissions): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('ui-'.$user->id, array_merge(['PORTAL.management'], $permissions)));

    return $user;
}

function tm(): string
{
    return BusinessDate::now()->addDay()->toDateString();
}

describe('list and detail', function () {
    it('lists parameters with a provisional (DEC) marker and filters them', function () {
        $viewer = uiUser(['CFG.view']);
        SystemParameter::create(['key' => 'ntf.retry.max_attempts', 'value' => 4, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        $this->actingAs($viewer)->get(route('cfg.index'))->assertOk()->assertSee(__('cfg::cfg.params.auth.login.max_attempts.label'))
            ->assertSee(__('cfg::cfg.ui.provisional', ['dec' => 'DEC-08']));
        $this->actingAs($viewer)->get(route('cfg.index', ['provisional' => 1]))->assertOk()->assertDontSee(__('cfg::cfg.params.ntf.retry.max_attempts.label'));
        $this->actingAs($viewer)->get(route('cfg.index', ['group' => 'ntf']))->assertOk()->assertSee(__('cfg::cfg.params.ntf.retry.max_attempts.label'))->assertDontSee(__('cfg::cfg.params.auth.login.max_attempts.label'));
        $this->actingAs($viewer)->get(route('cfg.index', ['search' => 'tidak-ada-sama-sekali']))->assertOk()->assertSee(__('common.ui.empty_no_results_title'));
    });

    it('shows the current value, the version history with before and after, and hides write controls from a viewer', function () {
        $viewer = uiUser(['CFG.view']);
        SystemParameter::create(['key' => 'auth.login.max_attempts', 'value' => 8, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        $this->actingAs($viewer)->get(route('cfg.show', 'auth.login.max_attempts'))->assertOk()->assertSee(__('cfg::cfg.ui.history'))->assertSee('5 → ')
            ->assertDontSee(__('cfg::cfg.ui.save_draft'));
        $this->actingAs(uiUser(['CFG.configure']))->get(route('cfg.show', 'auth.login.max_attempts'))->assertOk()->assertSee(__('cfg::cfg.ui.save_draft'));
    });

    it('answers 404 for an unknown key', function () {
        $this->actingAs(uiUser(['CFG.view']))->get('/settings/parameters/tidak.ada.sama.sekali')->assertNotFound();
    });
});

describe('workflow through the pages', function () {
    it('runs draft, validate and approve with a second person; nothing is effective before the date', function () {
        $maker = uiUser(['CFG.configure']);
        $approver = uiUser(['CFG.publish', 'CFG.view']);
        $key = 'auth.login.max_attempts';

        $this->actingAs($maker)->post(route('cfg.draft', $key), ['value' => '7', 'effective_from' => tm(), 'reason' => 'uji', 'key' => 'a1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($maker)->post(route('cfg.validate', [$key, 1]), ['key' => 'a2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($maker)->post(route('cfg.publish', [$key, 1]), ['key' => 'a3'])->assertForbidden();
        $this->actingAs($approver)->get(route('cfg.show', $key))->assertSee(__('cfg::cfg.ui.publish'));
        $this->actingAs($approver)->post(route('cfg.publish', [$key, 1]), ['key' => 'a4'])->assertSessionHas('feedback.type', 'success');

        expect(SystemParameter::sole()->status)->toBe('approved')->and(app(Parameters::class)->get($key))->toBe(5)->and(app(Parameters::class)->get($key, BusinessDate::now()->addDay()))->toBe(7);
    });

    it('shows a validation error for a bad value and keeps nothing', function () {
        $maker = uiUser(['CFG.configure']);

        $this->actingAs($maker)->post(route('cfg.draft', 'auth.login.max_attempts'), ['value' => 'banyak', 'effective_from' => tm(), 'key' => 'b1'])->assertSessionHasErrors('value');
        expect(SystemParameter::count())->toBe(0);
    });

    it('denies self-approval of a critical parameter with a reference ID', function () {
        $both = uiUser(['CFG.configure', 'CFG.publish']);
        $key = 'auth.login.max_attempts';
        $this->actingAs($both)->post(route('cfg.draft', $key), ['value' => '7', 'effective_from' => tm(), 'key' => 'c1']);
        $this->actingAs($both)->post(route('cfg.validate', [$key, 1]), ['key' => 'c2']);

        $this->actingAs($both)->post(route('cfg.publish', [$key, 1]), ['key' => 'c3'])->assertSessionHas('feedback.type', 'error');
        expect(SystemParameter::sole()->status)->toBe('validated');
    });

    it('returns a validated version with a reason and rolls back through a new version', function () {
        $maker = uiUser(['CFG.configure']);
        $approver = uiUser(['CFG.publish']);
        $key = 'ntf.retry.max_attempts';

        $this->actingAs($maker)->post(route('cfg.draft', $key), ['value' => '4', 'effective_from' => tm(), 'key' => 'd1']);
        $this->actingAs($maker)->post(route('cfg.validate', [$key, 1]), ['key' => 'd2']);
        $this->actingAs($approver)->post(route('cfg.return', [$key, 1]), ['key' => 'd3'])->assertSessionHasErrors('reason');
        $this->actingAs($approver)->post(route('cfg.return', [$key, 1]), ['reason' => 'terlalu tinggi', 'key' => 'd4'])->assertSessionHas('feedback.type', 'success');
        expect(SystemParameter::sole()->status)->toBe('draft');

        $this->actingAs($maker)->post(route('cfg.validate', [$key, 1]), ['key' => 'd5']);
        $this->actingAs($approver)->post(route('cfg.publish', [$key, 1]), ['key' => 'd6']);
        $this->actingAs($maker)->post(route('cfg.rollback', $key), ['source_version' => 1, 'effective_from' => BusinessDate::now()->addDays(3)->toDateString(), 'key' => 'd7'])->assertSessionHas('feedback.type', 'success');

        expect(SystemParameter::where('key', $key)->count())->toBe(2)->and(SystemParameter::where('version', 2)->sole()->status)->toBe('draft');
    });
});

describe('import', function () {
    it('previews an uploaded file, then applies it as drafts', function () {
        $maker = uiUser(['CFG.configure']);
        $json = json_encode([['key' => 'auth.login.max_attempts', 'value' => 6, 'effective_from' => tm()]]);
        $file = UploadedFile::fake()->createWithContent('params.json', $json);

        $response = $this->actingAs($maker)->post(route('cfg.import.preview'), ['file' => $file]);
        $response->assertRedirect();
        $url = $response->headers->get('Location');
        $this->actingAs($maker)->get($url)->assertOk()->assertSee(__('cfg::cfg.ui.preview_valid', ['count' => 1]))->assertSee(__('cfg::cfg.ui.apply_as_drafts'));

        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->actingAs($maker)->post(route('cfg.import.apply'), ['token' => $query['token'], 'key' => 'i1'])->assertRedirect(route('cfg.index'))->assertSessionHas('feedback.type', 'success');

        expect(SystemParameter::sole()->status)->toBe('draft');
    });

    it('shows row errors and offers no apply button for an invalid file; rejects other extensions', function () {
        $maker = uiUser(['CFG.configure']);
        $bad = UploadedFile::fake()->createWithContent('params.json', json_encode([['key' => 'auth.login.max_attempts', 'value' => 999, 'effective_from' => tm()]]));

        $url = $this->actingAs($maker)->post(route('cfg.import.preview'), ['file' => $bad])->headers->get('Location');
        $this->actingAs($maker)->get($url)->assertOk()->assertSee(__('cfg::cfg.ui.preview_invalid'))->assertDontSee(__('cfg::cfg.ui.apply_as_drafts'));
        $this->actingAs($maker)->post(route('cfg.import.preview'), ['file' => UploadedFile::fake()->createWithContent('x.txt', 'abc')])->assertSessionHasErrors('file');
    });

    it('does not let someone else use my preview token', function () {
        $maker = uiUser(['CFG.configure']);
        $other = uiUser(['CFG.configure']);
        $file = UploadedFile::fake()->createWithContent('params.json', json_encode([['key' => 'auth.login.max_attempts', 'value' => 6, 'effective_from' => tm()]]));
        $url = $this->actingAs($maker)->post(route('cfg.import.preview'), ['file' => $file])->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->actingAs($other)->post(route('cfg.import.apply'), ['token' => $query['token'], 'key' => 'i2'])->assertNotFound();
        expect(SystemParameter::count())->toBe(0);
    });
});
