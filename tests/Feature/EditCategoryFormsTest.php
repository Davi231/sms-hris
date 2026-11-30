<?php

use App\Modules\Asset\Models\Asset;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Training\Models\Course;
use App\Support\Concurrency\RecordVersion;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OrgFixtures;

/*
| Regresi 2026-11-30: formulir UBAH empat master selalu error karena argumen pemeriksa versi terbalik. Setiap formulir harus menyimpan
| dengan versi terbaru dan menolak versi usang (UX-14).
*/

beforeEach(fn () => A::boot());

it('saves an edit with the current version and rejects a stale one', function (Closure $make, string $url, array $payload, string $column, array $permissions) {
    $row = $make();
    $user = OrgFixtures::user($permissions)->fresh();
    $version = RecordVersion::of($row);

    $this->actingAs($user)->post(str_replace('{id}', (string) $row->id, $url), $payload + ['version' => $version, 'key' => 'edit-1'])->assertRedirect()->assertSessionHasNoErrors();
    expect($row->fresh()->{$column})->toBe($payload[$column]);

    $this->post(str_replace('{id}', (string) $row->id, $url), [$column => 'Usang'] + $payload + ['version' => $version, 'key' => 'edit-2'])->assertSessionHasErrors('version');
    expect($row->fresh()->{$column})->toBe($payload[$column]);
})->with([
    'kategori helpdesk' => [fn () => TicketCategory::create(['code' => 'UJI', 'name' => 'Lama', 'queue' => 'general'])->fresh(), '/helpdesk/categories/{id}',
        ['name' => 'Baru', 'queue' => 'general', 'default_priority' => 'normal', 'status' => 'active'], 'name', ['HLP.configure']],
    'kategori klaim' => [fn () => ClaimCategory::create(['code' => 'UJI', 'name' => 'Lama'])->fresh(), '/reimbursements/categories/{id}',
        ['name' => 'Baru', 'status' => 'active'], 'name', ['REI.view', 'REI.configure']],
    'aset' => [fn () => Asset::create(['code' => 'UJI-1', 'name' => 'Lama', 'type' => 'Alat', 'kind' => 'unit', 'created_by' => 1])->fresh(), '/assets/{id}',
        ['name' => 'Baru', 'type' => 'Alat'], 'name', ['AST.view', 'AST.manage']],
    'pelatihan' => [fn () => Course::create(['code' => 'UJI', 'name' => 'Lama', 'provider' => 'x'])->fresh(), '/training/courses/{id}',
        ['name' => 'Baru', 'provider' => 'x', 'status' => 'active'], 'name', ['TRN.view', 'TRN.manage']],
]);
