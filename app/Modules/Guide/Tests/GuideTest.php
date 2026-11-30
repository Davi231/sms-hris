<?php

use App\Models\User;
use App\Modules\Guide\GuideCatalog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Tests\Support\Rbac;

/* Menu Panduan (permintaan pemilik proyek 2026-11-30, di luar PRD J): petunjuk pemakaian per portal, hanya untuk menu yang dapat dibuka. */

function guideUser(array $permissions, array $scopes = [['company']]): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('guide-'.$user->id, $permissions), $scopes);

    return $user->fresh();
}

/** Semua izin yang disebut katalog satu portal, ditambah izin portalnya. */
function everything(string $portal): array
{
    return collect(GuideCatalog::TOPICS[$portal])->flatMap(fn (array $t) => $t['can'])->push('PORTAL.'.$portal)->unique()->values()->all();
}

it('lists only the topics for menus the user can open', function () {
    $user = guideUser(['PORTAL.management', 'ATT.view']);

    $this->actingAs($user)->get('/guide')->assertOk()
        ->assertSee(__('guide::management.attendance.title'))->assertSee(__('guide::management.start.title'))
        ->assertDontSee(__('guide::management.payroll.title'));
    $this->get('/guide/attendance')->assertOk()->assertSee(__('guide::management.attendance.steps')[0])->assertSee('href="'.route('att.index').'"', false);
    $this->get('/guide/payroll')->assertNotFound();
    $this->get('/guide/tidak-ada')->assertNotFound();
});

it('keeps each portal to its own users', function () {
    $employee = guideUser(['PORTAL.employee', 'ATT.view', 'ATT.submit', 'ESS.view'], [['own']]);
    $client = guideUser(['PORTAL.client', 'CPT.view', 'CPT.feedback']);

    $this->actingAs($employee)->get('/employee/guide')->assertOk()->assertSee(__('guide::employee.attendance.title'))->assertDontSee(__('guide::employee.payslip.title'));
    $this->get('/employee/guide/attendance')->assertOk()->assertSee('Clock In')->assertSee('href="'.route('att.mine').'"', false);
    $this->get('/guide')->assertForbidden();
    $this->get('/client/guide')->assertForbidden();

    $this->actingAs($client)->get('/client/guide')->assertOk()->assertSee(__('guide::client.overview.title'));
    $this->get('/client/guide/feedback')->assertOk();
    $this->get('/employee/guide')->assertForbidden();
    $this->get('/guide/start')->assertForbidden();
});

it('requires signing in', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/guide', '/employee/guide', '/client/guide', '/guide/start']);

it('searches titles and steps and says when nothing matches', function () {
    $user = guideUser(everything('management'));

    $this->actingAs($user)->get('/guide?q=Ekspor+bank')->assertOk()->assertSee(__('guide::management.payroll.title'))->assertDontSee(__('guide::management.sites.title'));
    $this->get('/guide?q=zzzz-tidak-ada')->assertOk()->assertSee(__('guide::guide.ui.no_results_title'))->assertSee('href="'.route('guide.index').'"', false);
});

it('has complete text in both languages for every topic and no orphan text', function (string $portal, string $locale) {
    app()->setLocale($locale);
    $topics = GuideCatalog::TOPICS[$portal];

    expect(array_keys(trans('guide::'.$portal)))->toEqualCanonicalizing(array_keys($topics));

    foreach ($topics as $key => $topic) {
        $text = trans("guide::{$portal}.{$key}");

        expect($text['title'] ?? '')->not->toBe('')->and($text['summary'] ?? '')->not->toBe('')
            ->and($text['steps'] ?? [])->not->toBeEmpty()
            ->and($topic['route'] === null || Route::has($topic['route']))->toBeTrue("rute {$portal}.{$key} tidak ada")
            ->and(__('guide::guide.group.'.$topic['group']))->not->toStartWith('guide::');
    }
})->with(['management', 'employee', 'client'])->with(['id', 'en']);

it('renders every topic page', function (string $portal, string $prefix, string $locale) {
    $user = guideUser(everything($portal));
    $user->forceFill(['locale' => $locale])->save();
    $this->actingAs($user);

    foreach (array_keys(GuideCatalog::TOPICS[$portal]) as $key) {
        $this->get("{$prefix}/{$key}")->assertOk()->assertDontSee('guide::');
    }
})->with([['management', '/guide'], ['employee', '/employee/guide'], ['client', '/client/guide']])->with(['id', 'en']);

it('quotes only labels that exist in the interface', function (string $locale) {
    $normal = fn (string $text) => mb_strtolower(trim(preg_replace('/\s*\([^)]*\)$/u', '', $text)));
    $labels = collect([...glob(base_path("lang/{$locale}/*.php")), ...glob(base_path("app/Modules/*/lang/{$locale}/*.php"))])
        ->reject(fn (string $file) => str_contains($file, '/Modules/Guide/'))
        ->flatMap(fn (string $file) => Arr::flatten(require $file))->filter(fn (mixed $value) => is_string($value))
        ->flatMap(fn (string $text) => [mb_strtolower($text), $normal($text)])->flip();

    foreach (array_keys(GuideCatalog::TOPICS) as $portal) {
        preg_match_all('/"([^"]+)"/u', implode("\n", Arr::flatten(require base_path("app/Modules/Guide/lang/{$locale}/{$portal}.php"))), $quoted);

        foreach (array_unique($quoted[1]) as $label) {
            expect($labels->has(mb_strtolower($label)) || $labels->has($normal($label)))->toBeTrue("{$locale}/{$portal}: label \"{$label}\" tidak ada di antarmuka");
        }
    }
})->with(['id', 'en']);

it('is reachable from the menu of each portal', function () {
    $this->actingAs(guideUser(['PORTAL.management']))->get('/guide')->assertSee('href="'.route('guide.index').'"', false)->assertSee(__('common.nav.management.guide'));

    $this->flushSession();
    $employee = guideUser(['PORTAL.employee', 'ESS.view'], [['own']]);
    $this->actingAs($employee)->get(route('ess.activity'))->assertOk()->assertSee('href="'.route('guide.employee.index').'"', false);

    $this->flushSession();
    $this->actingAs(guideUser(['PORTAL.client', 'CPT.view']))->get(route('cpt.home'))->assertOk()->assertSee('href="'.route('guide.client.index').'"', false);
});
