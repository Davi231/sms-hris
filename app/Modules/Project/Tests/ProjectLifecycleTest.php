<?php

use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\SubmitProject;
use App\Modules\Project\Database\Seeders\ProjectSeeder;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Project\ProjectGate;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClientFixtures as C;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as F;

/*
| PRO-001 proyek (klien, layanan, periode, PIC, status), WF Draft -> approval -> Active, UAT-CLI (klien non-Active tidak menerima proyek) dan UAT-PRO.
*/

beforeEach(fn () => F::boot());

describe('master layanan', function () {
    it('seeds the 19 services in the four groups of the company profile, and re-running changes nothing', function () {
        (new ProjectSeeder)->run();

        expect(ServiceType::count())->toBe(19)
            ->and(ServiceType::query()->selectRaw('service_group, count(*) c')->groupBy('service_group')->pluck('c', 'service_group')->all())
            ->toEqual(['agency' => 5, 'facility' => 6, 'security' => 2, 'support' => 6]);
    });
});

describe('create', function () {
    it('creates a draft for an active client with history and a critical audit entry', function () {
        $manager = F::manager();

        $project = F::draft($manager, ['code' => 'jkt-01', 'name' => 'Cleaning Kantor Pusat']);

        expect($project->status)->toBe('draft')->and($project->code)->toBe('JKT-01')->and($project->changes)->toHaveCount(1)
            ->and(AuditLog::where('action', 'project.created')->sole()->critical)->toBeTrue();
    });

    it('UAT-CLI: refuses a new project for a draft or inactive client', function () {
        $inactive = C::active();
        app(DeactivateClient::class)->handle(C::ops(), $inactive, 'selesai', 'd1');

        expect(fn () => F::draft(null, ['client_id' => $inactive->id]))->toThrow(ValidationException::class)
            ->and(fn () => F::draft(null, ['client_id' => C::draft()->id]))->toThrow(ValidationException::class)
            ->and(fn () => F::draft(null, ['client_id' => 9999]))->toThrow(ValidationException::class)
            ->and(Project::count())->toBe(0);
    });

    it('rejects bad data', function (array $override) {
        F::draft(null, ['code' => 'TAKEN']);

        expect(fn () => F::draft(null, $override))->toThrow(ValidationException::class)->and(Project::count())->toBe(1);
    })->with([
        'bad code' => [['code' => 'a b!']],
        'duplicate code' => [['code' => 'taken']],
        'blank name' => [['name' => ' ']],
        'end before start' => [['start_date' => '2027-05-01', 'end_date' => '2027-04-01']],
        'unreadable date' => [['start_date' => 'bukan tanggal']],
        'unknown service' => [['service_type_id' => 9999]],
        'unknown PIC' => [['pic_user_id' => 9999]],
    ]);

    it('rejects a deactivated service type', function () {
        $id = F::service('DRIVER');
        ServiceType::whereKey($id)->update(['is_active' => false]);

        expect(fn () => F::draft(null, ['service_type_id' => $id]))->toThrow(ValidationException::class);
    });

    it('needs PRO.manage with company scope to create, and runs once per key', function () {
        $client = F::client()->id;

        expect(fn () => F::draft(O::user(['PRO.view']), ['client_id' => $client]))->toThrow(AuthorizationException::class)
            ->and(fn () => F::draft(F::manager([['project', 1]]), ['client_id' => $client]))->toThrow(AuthorizationException::class);

        $manager = F::manager();
        $data = F::data(['client_id' => $client]);
        $make = fn () => app(SaveProject::class)->handle($manager, null, $data, 'same');
        expect($make())->not->toBeNull()->and($make())->toBeNull()->and(Project::count())->toBe(1);
    });
});

describe('approval (Draft -> Active)', function () {
    it('becomes active only after a second person approves', function () {
        $manager = F::manager();
        $reviewer = F::reviewer();
        $project = F::draft($manager);

        $request = app(SubmitProject::class)->handle($manager, $project, 's1');
        expect($request->transaction_type)->toBe('pro.project')->and($project->fresh()->status)->toBe('in_review');
        app(ApprovalEngine::class)->decide($request, $reviewer, 'approve', null, 'd1');

        $active = $project->fresh();
        expect($active->status)->toBe('active')->and($active->approved_by)->toBe($reviewer->id)->and(AuditLog::where('action', 'project.activated')->sole()->critical)->toBeTrue()
            ->and($active->changes->first()->summary['to'])->toBe('active');
    });

    it('does not let the submitter approve their own project', function () {
        $both = O::user(['PRO.view', 'PRO.manage', 'PRO.review']);
        $project = F::draft($both);
        $request = app(SubmitProject::class)->handle($both, $project, 's1');

        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class)->and($project->fresh()->status)->toBe('in_review');
    });

    it('can be returned or rejected, then edited back to draft and resubmitted; in review it is frozen', function () {
        $manager = F::manager();
        $project = F::draft($manager);
        $request = app(SubmitProject::class)->handle($manager, $project, 's1');

        expect(fn () => app(SaveProject::class)->handle($manager, $project, ['name' => 'Saat reviu'], 'e1'))->toThrow(ValidationException::class);
        app(ApprovalEngine::class)->decide($request, F::reviewer(), 'reject', 'Periode salah', 'd1');
        expect($project->fresh()->status)->toBe('rejected');

        $edited = app(SaveProject::class)->handle($manager, $project->fresh(), ['name' => 'Diperbaiki'], 'e2');
        expect($edited->status)->toBe('draft');
        expect(app(SubmitProject::class)->handle($manager, $edited, 's2'))->not->toBeNull();
    });

    it('re-checks the client and the period at approval', function () {
        $manager = F::manager();
        $client = F::client();
        $project = F::draft($manager, ['client_id' => $client->id]);
        $request = app(SubmitProject::class)->handle($manager, $project, 's1');

        $client->update(['status' => 'inactive']);
        expect(fn () => app(ApprovalEngine::class)->decide($request, F::reviewer(), 'approve', null, 'd1'))->toThrow(ValidationException::class)
            ->and($project->fresh()->status)->toBe('in_review');

        $client->update(['status' => 'active']);
        Carbon::setTestNow(now()->addYears(3));
        expect(fn () => app(ApprovalEngine::class)->decide($request->fresh(), F::reviewer(), 'approve', null, 'd2'))->toThrow(ValidationException::class);
        Carbon::setTestNow();
    });
});

describe('editing', function () {
    it('limits an ACTIVE project to name, end date and PIC, with history', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $pic = O::user([]);
        $otherClient = F::client();

        $updated = app(SaveProject::class)->handle($manager, $project, ['name' => 'Nama Baru', 'end_date' => BusinessDate::now()->addYears(2)->toDateString(), 'pic_user_id' => $pic->id, 'client_id' => $otherClient->id, 'start_date' => '2030-01-01'], 'e1');

        expect($updated->name)->toBe('Nama Baru')->and($updated->pic_user_id)->toBe($pic->id)->and($updated->client_id)->toBe($project->client_id)->and($updated->start_date->toDateString())->toBe($project->start_date->toDateString());
        $change = ProjectChange::where('project_id', $project->id)->where('kind', 'profile')->sole();
        expect(array_keys($change->summary))->toEqualCanonicalizing(['name', 'end_date', 'pic_user_id'])->and($change->summary['name']['before'])->toBe('Proyek Contoh');
    });

    it('refuses to move the end of an active project into the past, and respects scope', function () {
        $project = F::active(null, ['start_date' => BusinessDate::today()]);

        expect(fn () => app(SaveProject::class)->handle(F::manager(), $project, ['end_date' => BusinessDate::now()->subDay()->toDateString()], 'e1'))->toThrow(ValidationException::class)
            ->and(fn () => app(SaveProject::class)->handle(F::manager([['project', $project->id + 50]]), $project, ['name' => 'X'], 'e2'))->toThrow(AuthorizationException::class)
            ->and(app(SaveProject::class)->handle(F::manager([['project', $project->id]]), $project, ['name' => 'Boleh'], 'e3')->name)->toBe('Boleh');
    });

    it('keeps the history append-only', function () {
        F::draft();
        $row = ProjectChange::first();

        expect(fn () => $row->update(['reason' => 'x']))->toThrow(RuntimeException::class)->and(fn () => $row->delete())->toThrow(RuntimeException::class);
    });
});

describe('gate for assignments (UAT-PRO)', function () {
    it('accepts only an active project inside its period', function () {
        $gate = app(ProjectGate::class);
        $project = F::active(null, ['end_date' => BusinessDate::now()->addMonth()->toDateString()]);

        expect($gate->assertCanReceiveAssignments($project, BusinessDate::now())->id)->toBe($project->id)
            ->and(fn () => $gate->assertCanReceiveAssignments($project, BusinessDate::now()->addMonths(2)))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveAssignments($project, BusinessDate::now()->subDay()))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveAssignments(F::draft(), BusinessDate::now()))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveAssignments(9999, BusinessDate::now()))->toThrow(ValidationException::class);

        foreach (['closing', 'closed'] as $status) {
            $project->update(['status' => $status]);
            expect(fn () => $gate->assertCanReceiveAssignments($project, BusinessDate::now()))->toThrow(ValidationException::class);
        }
    });
});
