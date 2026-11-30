<?php

use App\Modules\Asset\Actions\AdjustStock;
use App\Modules\Asset\Actions\HandOverAsset;
use App\Modules\Asset\Actions\ProgressAsset;
use App\Modules\Asset\Actions\ReturnAsset;
use App\Modules\Asset\Actions\SaveAsset;
use App\Modules\Asset\Models\Handover;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OrgFixtures;
use Tests\Support\Rbac;

beforeEach(function () {
    A::boot();
    Storage::fake('asset');
    $this->a = A::worker();
    $this->ga = OrgFixtures::user(['AST.view', 'AST.manage'])->fresh();
    $this->key = fn () => (string) Str::uuid();
    $this->make = fn (array $data = []) => app(SaveAsset::class)->handle($this->ga, $data + ['code' => 'HT-001', 'name' => 'Handy talkie', 'type' => 'Radio', 'kind' => 'unit'], ($this->key)());
});

it('keeps one active holder per unit and records damage with an incident report', function () {
    $asset = ($this->make)();
    $give = app(HandOverAsset::class);
    $handover = $give->handle($this->ga, $asset, ['employee_number' => $this->a['employee']->employee_number], ($this->key)());

    expect(fn () => $give->handle($this->ga, $asset->fresh(), ['site_id' => $this->a['placement']->site_id], ($this->key)()))->toThrow(ValidationException::class)
        ->and(fn () => ($this->make)())->toThrow(ValidationException::class)
        ->and(fn () => app(ReturnAsset::class)->handle($this->ga, $handover, ['outcome' => 'damaged'], ($this->key)()))->toThrow(ValidationException::class);

    app(ReturnAsset::class)->handle($this->ga, $handover, ['outcome' => 'damaged', 'incident_report' => 'Antena patah'], ($this->key)());
    expect($asset->fresh()->status)->toBe('repair')->and(fn () => $give->handle($this->ga, $asset->fresh(), ['employee_number' => $this->a['employee']->employee_number], ($this->key)()))->toThrow(ValidationException::class);
    app(ProgressAsset::class)->handle($this->ga, $asset->fresh(), 'repaired', 'Sudah diganti', ($this->key)());
    expect($asset->fresh()->status)->toBe('available');
});

it('records consumables against stock without going negative', function () {
    $shirt = ($this->make)(['code' => 'SRG-01', 'name' => 'Seragam', 'type' => 'Seragam', 'kind' => 'consumable']);
    app(AdjustStock::class)->handle($this->ga, $shirt, '10', 'Pembelian', ($this->key)());
    app(HandOverAsset::class)->handle($this->ga, $shirt->fresh(), ['employee_number' => $this->a['employee']->employee_number, 'quantity' => 3], ($this->key)());

    expect($shirt->fresh()->stock)->toBe(7)->and(fn () => app(AdjustStock::class)->handle($this->ga, $shirt->fresh(), '-8', 'x', ($this->key)()))->toThrow(ValidationException::class)
        ->and(Handover::query()->outstanding()->count())->toBe(0);
});

it('shows the management pages and my own assets', function () {
    $asset = ($this->make)(['site_id' => $this->a['placement']->site_id]);
    $this->actingAs($this->ga)->post("/assets/{$asset->id}/handover", ['employee_number' => $this->a['employee']->employee_number, 'key' => 'h1'])->assertRedirect();
    $this->get('/assets')->assertOk()->assertSee('HT-001');
    $this->get('/assets/'.$asset->id)->assertOk()->assertSee($this->a['employee']->employee_number);
    $this->get('/assets/recap')->assertOk()->assertSee('Radio');
    Rbac::grant($this->a['user'], Rbac::role('ast-me', ['AST.view']), [['own']]);
    $this->actingAs($this->a['user']->fresh())->get('/employee/assets')->assertOk()->assertSee('HT-001');
});
