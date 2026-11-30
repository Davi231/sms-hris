<?php

use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\ClientScope;
use App\Modules\Client\Models\Client;
use App\Modules\Project\Actions\CloseProject;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\StartClosing;
use App\Modules\Project\Models\Project;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Project\ProjectScope;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClientFixtures as C;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as F;

/*
| PRO-004 / EX-PRO penutupan (Active -> Closing -> Closed) dan sambungan ke CLI (proyek aktif, ringkasan, scope).
*/

beforeEach(fn () => F::boot());

function closing(): array
{
    $manager = F::manager();
    $project = F::active($manager);

    return [$manager, app(StartClosing::class)->handle($manager, $project, 'Kontrak berakhir', 'c-'.uniqid())];
}

describe('closing', function () {
    it('moves an active project to Closing with a reason; other statuses are refused', function () {
        $manager = F::manager();
        $project = F::active($manager);

        expect(fn () => app(StartClosing::class)->handle($manager, $project, ' ', 'c0'))->toThrow(ValidationException::class)
            ->and(fn () => app(StartClosing::class)->handle(O::user(['PRO.view']), $project, 'x', 'c1'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(StartClosing::class)->handle($manager, F::draft(), 'x', 'c2'))->toThrow(ValidationException::class);

        $closing = app(StartClosing::class)->handle($manager, $project, 'Kontrak berakhir', 'c3');
        expect($closing->status)->toBe('closing')->and($closing->closing_at)->not->toBeNull()->and($closing->close_reason)->toBe('Kontrak berakhir');
    });

    it('is blocked by open placements, manpower requests or transactions, naming them', function () {
        [$manager, $project] = closing();
        app(ProjectIntegrations::class)->registerBlockers('assignments', fn () => [['label' => 'Budi - Gedung A'], ['label' => 'Siti - Gedung B']]);

        try {
            app(CloseProject::class)->handle($manager, $project, 'Selesai', true, 'x1');
            $this->fail('seharusnya terhalang');
        } catch (ValidationException $e) {
            expect($e->errors()['project'][0])->toContain('Budi - Gedung A')->toContain('2');
        }
        expect($project->fresh()->status)->toBe('closing');
    });

    it('needs an explicit acknowledgement while some data is not available (not treated as zero)', function () {
        [$manager, $project] = closing();

        expect(fn () => app(CloseProject::class)->handle($manager, $project, 'Selesai', false, 'x1'))->toThrow(ValidationException::class);

        $closed = app(CloseProject::class)->handle($manager, $project, 'Selesai', true, 'x2');
        $missing = ['open_transactions']; // penempatan sudah disediakan ASN, permintaan tenaga oleh MAN
        expect($closed->status)->toBe('closed')->and($closed->closed_at)->not->toBeNull()
            ->and($closed->changes->first()->summary['unknown_acknowledged'])->toBe($missing)
            ->and(AuditLog::where('action', 'project.closed')->sole()->metadata['unknown_acknowledged'])->toBe($missing);
    });

    it('closes without acknowledgement once every provider reports nothing open', function () {
        [$manager, $project] = closing();
        foreach (ProjectIntegrations::BLOCKER_KINDS as $kind) {
            app(ProjectIntegrations::class)->registerBlockers($kind, fn () => []);
        }

        expect(app(CloseProject::class)->handle($manager, $project, 'Selesai', false, 'x1')->status)->toBe('closed');
    });

    it('only closes from Closing, with a reason, once; a closed project cannot change', function () {
        [$manager, $project] = closing();

        expect(fn () => app(CloseProject::class)->handle($manager, F::active($manager), 'x', true, 'x0'))->toThrow(ValidationException::class)
            ->and(fn () => app(CloseProject::class)->handle($manager, $project, '', true, 'x1'))->toThrow(ValidationException::class);

        app(CloseProject::class)->handle($manager, $project, 'Selesai', true, 'same');
        expect(app(CloseProject::class)->handle($manager, $project, 'Selesai', true, 'same'))->toBeNull()
            ->and(fn () => app(SaveProject::class)->handle($manager, $project->fresh(), ['name' => 'X'], 'e1'))->toThrow(ValidationException::class)
            ->and(Project::whereKey($project->id)->exists())->toBeTrue();
    });
});

describe('client integration', function () {
    it('counts active and closing projects for the client and blocks its direct deactivation', function () {
        $client = F::client();
        $manager = F::manager();
        $active = F::active($manager, ['client_id' => $client->id, 'name' => 'Proyek Berjalan']);
        F::draft($manager, ['client_id' => $client->id]);
        $integrations = app(ClientIntegrations::class);

        expect($integrations->summary($client->id))->toBe(['projects_active' => 1, 'employees_placed' => 0])
            ->and(array_column($integrations->activeProjects($client->id), 'name'))->toBe(['Proyek Berjalan'])
            ->and(fn () => app(DeactivateClient::class)->handle(C::ops(), $client, 'tutup', 'd1'))->toThrow(ValidationException::class);

        app(StartClosing::class)->handle($manager, $active, 'selesai', 'c1');
        expect($integrations->summary($client->id)['projects_active'])->toBe(1); // Closing masih berjalan
        app(CloseProject::class)->handle($manager, $active->fresh(), 'selesai', true, 'x1');
        expect($integrations->summary($client->id)['projects_active'])->toBe(0)
            ->and(app(DeactivateClient::class)->handle(C::ops(), $client, 'tutup', 'd2')->status)->toBe('inactive');
    });

    it('lets a project-scoped user see the project and its client only', function () {
        $a = F::active(null, ['name' => 'Milik Saya']);
        F::active();
        $user = O::user(['PRO.view', 'CLI.view'], [['project', $a->id]]);

        expect(app(ProjectScope::class)->apply(Project::query(), $user, 'PRO.view')->pluck('id')->all())->toBe([$a->id])
            ->and(app(ClientScope::class)->apply(Client::query(), $user, 'CLI.view')->pluck('id')->all())->toBe([$a->client_id])
            ->and(app(ProjectScope::class)->apply(Project::query(), O::user(['PRO.view'], [['site', 3]]), 'PRO.view')->count())->toBe(0);
    });
});
