<?php

use App\Models\User;
use App\Modules\Audit\AuditDomains;
use App\Modules\Audit\Models\AuditDomain;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Rbac;

/*
| UI-AUD-01 (/audit): akses terbatas (permission, domain, rentang waktu), security log terpisah, filter,
| ekspor berizin dengan redaksi, akses audit ikut diaudit, dan log tidak dapat diubah lewat UI.
*/

beforeEach(fn () => app(AuditDomains::class)->sync());

function auditUser(array $permissions, array $scopes = [['company']]): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('aud-'.$user->id, $permissions), $scopes);

    return $user;
}

function auditRow(string $action, array $attributes = []): AuditLog
{
    return AuditLog::create($attributes + ['action' => $action, 'occurred_at' => now(), 'result' => 'success', 'critical' => false]);
}

describe('visibility', function () {
    it('shows normal events to AUD.view and keeps security events from it', function () {
        auditRow('rbac.role.created');
        auditRow('auth.login.failed', ['result' => 'denied']);
        auditRow('access.denied', ['result' => 'denied']);

        $this->actingAs(auditUser(['AUD.view']))->get(route('audit.index'))->assertOk()
            ->assertSee('rbac.role.created')->assertDontSee('auth.login.failed')->assertDontSee('access.denied');
    });

    it('shows security events only with AUD.security_log (or AUD.review)', function () {
        auditRow('rbac.role.created');
        auditRow('auth.login.failed', ['result' => 'denied']);

        $this->actingAs(auditUser(['AUD.security_log']))->get(route('audit.index'))->assertOk()->assertSee('auth.login.failed')->assertDontSee('rbac.role.created');
        $this->actingAs(auditUser(['AUD.review']))->get(route('audit.index'))->assertOk()->assertSee('auth.login.failed')->assertSee('rbac.role.created');
    });

    it('limits the log to the audit domains of a resource scope', function () {
        auditRow('rbac.role.created');
        auditRow('approval.approved');
        $rbac = AuditDomain::where('key', 'rbac')->value('id');

        $this->actingAs(auditUser(['AUD.view'], [['resource', 'audit_domain', $rbac]]))->get(route('audit.index'))->assertOk()
            ->assertSee('rbac.role.created')->assertDontSee('approval.approved');
    });

    it('limits the log to the configured time window', function () {
        auditRow('rbac.role.created', ['occurred_at' => now()->subDays(10)]);
        auditRow('rbac.role.revoked', ['occurred_at' => now()->subDays(400)]);
        $viewer = auditUser(['AUD.view']);

        $this->actingAs($viewer)->get(route('audit.index'))->assertSee('rbac.role.created')->assertDontSee('rbac.role.revoked');

        SystemParameter::create(['key' => 'aud.view_window_days', 'value' => 5, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        $this->actingAs($viewer)->get(route('audit.index'))->assertDontSee('rbac.role.created');
    });

    it('refuses the page without any AUD permission, and sends guests to login', function () {
        $this->actingAs(User::factory()->create())->get(route('audit.index'))->assertForbidden();
        $this->actingAs(auditUser(['RBAC.view']))->get(route('audit.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('audit.index'))->assertRedirect(route('login'));
    });
});

describe('search and filters', function () {
    it('filters by result, critical, date range, and text', function () {
        $actor = User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@example.test']);
        auditRow('rbac.assignment.created', ['actor_id' => $actor->id, 'critical' => true, 'occurred_at' => now()->subDays(3)]);
        auditRow('rbac.assignment.revoked', ['result' => 'failed', 'occurred_at' => now()->subDays(20)]);
        auditRow('approval.approved', ['occurred_at' => now()->subDay()]);
        $viewer = auditUser(['AUD.view']);

        $get = fn (array $q) => $this->actingAs($viewer)->get(route('audit.index', $q));

        $get(['result' => 'failed'])->assertSee('rbac.assignment.revoked')->assertDontSee('rbac.assignment.created');
        $get(['critical' => '1'])->assertSee('rbac.assignment.created')->assertDontSee('approval.approved');
        $get(['from' => BusinessDate::now()->subDays(5)->toDateString(), 'to' => BusinessDate::today()])->assertSee('approval.approved')->assertDontSee('rbac.assignment.revoked');
        $get(['search' => 'siti@example.test'])->assertSee('rbac.assignment.created')->assertDontSee('approval.approved');
        $get(['search' => 'zzz-tidak-ada'])->assertSee(__('common.ui.empty_no_results_title'));
    });

    it('tells an empty log from a filter without results', function () {
        $this->actingAs(auditUser(['AUD.view']))->get(route('audit.index'))->assertOk()->assertSee(__('common.ui.empty_no_data_title'));
    });
});

describe('entry detail', function () {
    it('shows an entry the user may see, redacted, and records that it was opened', function () {
        $row = auditRow('rbac.role.created', ['metadata' => ['key' => 'pay_viewer', 'password' => 'rahasia'], 'object_type' => 'App\\Role', 'object_id' => '7']);
        $viewer = auditUser(['AUD.view']);

        $this->actingAs($viewer)->get(route('audit.show', $row))->assertOk()->assertSee('pay_viewer')->assertSee('[redacted]')->assertDontSee('rahasia');

        $log = AuditLog::where('action', 'audit.entry.viewed')->sole();
        expect($log->actor_id)->toBe($viewer->id)->and($log->object_id)->toBe((string) $row->id);
    });

    it('answers 404 for an entry outside the visible set (no existence leak)', function () {
        $secret = auditRow('auth.login.failed', ['result' => 'denied']);
        $outsideDomain = auditRow('approval.approved');
        $rbac = AuditDomain::where('key', 'rbac')->value('id');

        $this->actingAs(auditUser(['AUD.view']))->get(route('audit.show', $secret))->assertNotFound();
        $this->actingAs(auditUser(['AUD.view'], [['resource', 'audit_domain', $rbac]]))->get(route('audit.show', $outsideDomain))->assertNotFound();
    });
});

describe('access is audited', function () {
    it('records that the list was read, with the filters and no data', function () {
        auditRow('rbac.role.created');
        $viewer = auditUser(['AUD.view']);

        $this->actingAs($viewer)->get(route('audit.index', ['result' => 'success']))->assertOk();

        $log = AuditLog::where('action', 'audit.viewed')->sole();
        expect($log->actor_id)->toBe($viewer->id)->and($log->metadata)->toMatchArray(['filters' => ['result' => 'success']]);
    });

    it('records a review sign-off as a critical event', function () {
        $reviewer = auditUser(['AUD.review']);

        $this->actingAs($reviewer)->post(route('audit.review'), ['from' => '2026-11-01', 'to' => '2026-11-25', 'note' => 'Tinjauan bulanan selesai'])->assertSessionHas('feedback.type', 'success');

        expect(AuditLog::where('action', 'audit.reviewed')->sole()->critical)->toBeTrue();
        $this->actingAs(auditUser(['AUD.view']))->post(route('audit.review'), ['from' => '2026-11-01', 'to' => '2026-11-25', 'note' => 'tanpa hak'])->assertForbidden();
    });
});

describe('export', function () {
    it('needs AUD.export, which is separate from viewing', function () {
        $this->actingAs(auditUser(['AUD.view', 'AUD.security_log']))->post(route('audit.export'))->assertForbidden();
    });

    it('exports only what the user may see, redacted, with the IP masked, and audits it as critical', function () {
        auditRow('rbac.role.created', ['ip' => '203.0.113.77', 'metadata' => ['password' => 'rahasia', 'key' => 'k1']]);
        auditRow('auth.login.failed', ['result' => 'denied']);
        $exporter = auditUser(['AUD.view', 'AUD.export']);

        $response = $this->actingAs($exporter)->post(route('audit.export'));
        $csv = $response->streamedContent();

        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('text/csv')->and($response->headers->get('Content-Disposition'))->toContain('attachment');
        expect($csv)->toContain('rbac.role.created', '203.0.113.x')->not->toContain('203.0.113.77')->not->toContain('rahasia')->not->toContain('auth.login.failed');
        $log = AuditLog::where('action', 'audit.exported')->sole();
        expect($log->critical)->toBeTrue()->and($log->metadata)->toMatchArray(['rows' => 1]);
    });

    it('caps the number of rows from a parameter', function () {
        foreach (range(1, 5) as $i) {
            auditRow('rbac.role.created', ['object_id' => (string) $i]);
        }
        SystemParameter::create(['key' => 'aud.export_max_rows', 'value' => 2, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        $csv = $this->actingAs(auditUser(['AUD.view', 'AUD.export']))->post(route('audit.export'))->streamedContent();

        expect(substr_count($csv, 'rbac.role.created'))->toBe(2);
    });

    it('produces no file when the critical audit of the export cannot be written', function () {
        auditRow('rbac.role.created');
        $exporter = auditUser(['AUD.view', 'AUD.export']);
        app()->bind(AuditLogger::class, fn () => new class extends AuditLogger
        {
            public function record(string $action, mixed $actor = null, mixed $object = null, string $result = 'success', bool $critical = false, ?array $scope = null, ?int $version = null, array $metadata = []): ?AuditLog
            {
                if ($critical) {
                    throw new AuditFailedException('simulasi');
                }

                return null;
            }
        });

        $this->withoutExceptionHandling();
        expect(fn () => $this->actingAs($exporter)->post(route('audit.export')))->toThrow(AuditFailedException::class);
    });
});

describe('append-only', function () {
    it('has no route that changes or deletes audit entries', function () {
        $offenders = collect(Route::getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'audit')
            && array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE']))->map->uri()->all();

        expect($offenders)->toBe([]);
    });

    it('lists only GET and the permission-guarded POST actions under /audit', function () {
        $methods = collect(Route::getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'audit'))
            ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' '.$route->uri()))->sort()->values()->all();

        expect($methods)->toBe(['GET audit', 'GET audit/{entry}', 'POST audit/export', 'POST audit/review']);
    });
});
