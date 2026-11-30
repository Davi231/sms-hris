<?php

use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Client\Models\Client;
use App\Modules\Site\Models\Region;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\OrgFixtures as O;
use Tests\Support\SiteFixtures;

/*
| CLI-004 "daftar proyek aktif dan tenaga ditempatkan sesuai scope" (UX-07: tidak ada bocoran angka agregat): scope proyek/wilayah
| hanya melihat proyek dan penempatan dalam jangkauannya. Aturan penutupan klien tetap menghitung SEMUA proyek berjalan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    A::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array{client: Client, inside: array, outside: array, region: Region} */
function twoProjectClient(): array
{
    $region = SiteFixtures::region('AAA');
    $inside = A::slot(['name' => 'Proyek Dalam'], ['region_id' => $region->id]);
    $client = $inside['project']->client;
    $outside = A::slot(['name' => 'Proyek Luar', 'client_id' => $client->id]);
    A::place(null, $inside);
    A::place(null, $outside);
    A::place(null, $outside);

    return compact('client', 'inside', 'outside', 'region');
}

/** @return list<string> angka kartu ringkasan: [proyek aktif, tenaga ditempatkan] */
function clientFigures(string $html): array
{
    preg_match_all('/text-2xl font-bold tabular-nums">([^<]*)</', $html, $m);

    return $m[1];
}

it('shows a project scope only its own projects and placements', function (string $type) {
    ['client' => $client, 'inside' => $inside, 'region' => $region] = twoProjectClient();
    $user = O::user(['CLI.view'], [[$type, $type === 'project' ? $inside['project']->id : $region->id]]);

    $page = $this->actingAs($user)->get(route('cli.show', [$client, 'tab' => 'summary']))->assertOk()
        ->assertSee('Proyek Dalam')->assertDontSee('Proyek Luar')->assertSee(__('cli::cli.ui.scoped_note'));

    expect(clientFigures($page->getContent()))->toBe(['1', '1']);
    $this->actingAs($user)->get(route('cli.index'))->assertOk()->assertSee(__('cli::cli.ui.projects_active').': <span class="tabular-nums">1</span>', false);
})->with(['project', 'region']);

it('shows everything to a company scope', function () {
    ['client' => $client] = twoProjectClient();

    $page = $this->actingAs(O::user(['CLI.view']))->get(route('cli.show', [$client, 'tab' => 'summary']))->assertSee('Proyek Dalam')->assertSee('Proyek Luar')
        ->assertDontSee(__('cli::cli.ui.scoped_note'));

    expect(clientFigures($page->getContent()))->toBe(['2', '3']);
});

it('still treats running projects outside the scope as blocking closure, without naming or counting them', function () {
    ['client' => $client, 'inside' => $inside] = twoProjectClient();
    $inside['project']->update(['status' => 'closed']);
    $manager = O::user(['CLI.view', 'CLI.manage'], [['project', $inside['project']->id]]);

    $this->actingAs($manager)->get(route('cli.show', $client))->assertOk()->assertSee(__('cli::cli.ui.has_hidden_projects'))->assertSee(__('cli::cli.ui.override'))
        ->assertDontSee(__('cli::cli.ui.deactivate_title'))->assertDontSee('Proyek Luar');

    try {
        app(DeactivateClient::class)->handle($manager, $client, 'Selesai', 'd1');
        $this->fail('seharusnya ditolak');
    } catch (ValidationException $e) {
        expect($e->errors()['client'][0])->toBe(__('cli::cli.errors.has_hidden_projects'));
    }

    expect($client->fresh()->status)->toBe('active');
});
