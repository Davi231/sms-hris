<?php

use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use Illuminate\Support\Facades\Route;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\Rbac;

/*
| Setiap halaman tanpa parameter dibuka, lalu setiap formulir saring/cari di halaman itu dikirim (nilai bawaan, kata kunci, dan tiap pilihan
| terakhir). Tidak boleh ada galat server. Pengguna uji memegang semua izin dan field agar tidak ada halaman yang terlewat.
*/

beforeEach(function () {
    A::boot();
    $this->seed(RbacSeeder::class);
    $this->worker = A::worker();
    $this->user = $this->worker['user'];
    Rbac::grant($this->user, Rbac::role('semua', Permission::query()->pluck('key')->all(), array_fill_keys(array_keys(RoleMatrix::FIELDS), 'edit')), [['company']]);
    Rbac::grant($this->user, Rbac::role('semua-proyek', ['PORTAL.client', 'CPT.view', 'CPT.feedback']), [['project', $this->worker['placement']->project_id]]);
});

it('opens every page without parameters and submits every filter form on it', function () {
    $this->actingAs($this->user->fresh());
    $skip = ['logout', 'login', 'register', 'password.request', 'mfa.challenge', 'mfa.setup', 'mfa.recovery', 'login.no-access'];
    $pages = collect(Route::getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && str_starts_with((string) $r->getActionName(), 'App\\')
        && ! str_contains($r->uri(), '{') && ! in_array($r->getName(), $skip, true))->map(fn ($r) => '/'.ltrim($r->uri(), '/'))->unique()->values();
    $failures = [];
    $filters = 0;

    foreach ($pages as $page) {
        $response = $this->get($page);
        $status = $response->getStatusCode();

        if ($status >= 500) {
            $failures[] = "{$page} {$status} ".mb_substr((string) $response->exception?->getMessage(), 0, 200);

            continue;
        }

        if ($status !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            continue;
        }

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//form') as $form) {
            if (strtoupper($form->getAttribute('method')) !== 'GET') {
                continue;
            }

            $path = parse_url($form->getAttribute('action'), PHP_URL_PATH) ?: $page;
            $defaults = [];
            $variants = [];

            foreach ($xpath->query('.//input[@name]', $form) as $input) {
                $defaults[$input->getAttribute('name')] = $input->getAttribute('value');

                if (in_array($input->getAttribute('type'), ['search', 'text', ''], true)) {
                    $variants[] = [$input->getAttribute('name') => "a%_'\""];
                }
            }

            foreach ($xpath->query('.//select[@name]', $form) as $select) {
                $options = $xpath->query('.//option', $select);
                $name = $select->getAttribute('name');
                $defaults[$name] = ($xpath->query('.//option[@selected]', $select)->item(0) ?? $options->item(0))?->getAttribute('value') ?? '';

                foreach ($options as $option) {
                    $variants[] = [$name => $option->getAttribute('value')];
                }
            }

            foreach ([[], ...$variants] as $change) {
                $url = $path.'?'.http_build_query(array_merge($defaults, $change));
                $result = $this->get($url);
                $filters++;

                if ($result->getStatusCode() >= 500) {
                    $failures[] = "{$url} {$result->getStatusCode()} ".mb_substr((string) $result->exception?->getMessage(), 0, 200);
                }
            }
        }
    }

    fwrite(STDERR, 'HALAMAN '.$pages->count().' | PENGIRIMAN SARING '.$filters."\n");
    expect($failures)->toBe([])->and($filters)->toBeGreaterThan(50);
});

it('opens the role editor, workflow editor, and registration pages', function () {
    $this->get('/register')->assertOk();
    $this->actingAs($this->user->fresh());
    $this->get(route('rbac.roles.show', Role::query()->where('key', 'hr_general')->sole(), false))->assertOk();
    $this->get(route('approvals.workflows.create', absolute: false))->assertOk();
    $this->get(route('approvals.workflows.edit', ApprovalWorkflow::query()->firstOrFail(), false))->assertNotFound(); // hanya draf yang dapat diubah
    $draft = tap(ApprovalWorkflow::query()->firstOrFail()->replicate(), fn (ApprovalWorkflow $w) => $w->forceFill(['status' => 'draft', 'version' => 99])->save());
    $this->get(route('approvals.workflows.edit', $draft, false))->assertOk();
});
