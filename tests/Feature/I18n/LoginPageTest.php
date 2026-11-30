<?php

it('renders the login page in the chosen language', function (string $locale, array $texts) {
    $response = $this->withSession(['locale' => $locale])->get(route('login'));

    $response->assertOk()
        ->assertSee('<html lang="'.$locale.'"', false)
        ->assertSee($texts)
        // Tidak ada kunci terjemahan mentah yang bocor ke tampilan.
        ->assertDontSee('common.');
})->with([
    'id' => ['id', ['Selamat datang di SMS HRIS', 'Masuk ke akun Anda', 'Email atau username', 'Ingat saya', 'Lupa password?', 'Masuk']],
    'en' => ['en', ['Welcome to SMS HRIS', 'Sign in to your account', 'Email or username', 'Remember me', 'Forgot password?', 'Sign in']],
]);

it('defaults the login page to Indonesian', function () {
    $this->get(route('login'))->assertSee('<html lang="id"', false)->assertSee('Masuk ke akun Anda');
});

it('shows the language switcher with the current language marked', function () {
    $this->withSession(['locale' => 'en'])
        ->get(route('login'))
        ->assertSee('name="locale"', false)
        ->assertSee('value="id"', false)
        ->assertSee('value="en"', false)
        ->assertSee('aria-current="true"', false);
});
