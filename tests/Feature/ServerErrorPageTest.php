<?php

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/*
| State UI standar (DoD): galat server menampilkan pesan aman dengan ID referensi yang sama dengan yang tercatat di log.
*/

beforeEach(function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_galat-uji', fn () => throw new RuntimeException('rahasia internal: kata sandi basis data'));
});

it('shows a safe error page whose reference ID matches the log entry', function () {
    $logged = [];
    Log::listen(function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->context;
    });

    $response = $this->get('/_galat-uji')->assertStatus(500);
    $reference = $response->headers->get('X-Request-Id');

    $response->assertSee(__('common.errors.500.title'))->assertSee(__('common.ui.reference_id', ['id' => $reference]))->assertSee(__('common.errors.500.body'))
        ->assertDontSee('rahasia internal')->assertDontSee('RuntimeException');
    expect($reference)->not->toBeEmpty()->and(collect($logged)->contains(fn (array $context) => ($context['reference'] ?? null) === $reference))->toBeTrue();
});

it('speaks the visitor language', function () {
    $this->withSession(['locale' => 'en'])->get('/_galat-uji')->assertStatus(500)->assertSee('Something went wrong')->assertSee('Reference ID');
});

it('marks forms that download a file so they are not left in a loading state', function () {
    expect(file_get_contents(app_path('Modules/Audit/resources/views/index.blade.php')))->toMatch('/<form[^>]*route\(\'audit\.export\'\)[^>]*data-no-busy/')
        ->and(file_get_contents(resource_path('js/app.js')))->toContain("import './busy-forms'")
        ->and(file_get_contents(resource_path('js/busy-forms.js')))->toContain('data-no-busy')->toContain("addEventListener('submit'");
});
