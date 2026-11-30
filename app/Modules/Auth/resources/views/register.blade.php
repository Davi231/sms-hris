<x-layouts.guest :title="__('auth::auth.register.title')">
    <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.register.title') }}</h1>
    <p class="mb-6 mt-1 text-muted">{{ __('auth::auth.register.subtitle') }}</p>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
        @csrf
        {{-- Honeypot: disembunyikan dari pengguna; bot yang mengisinya diabaikan. --}}
        <div class="absolute -left-[9999px]" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <x-ui.input name="name" :label="__('auth::auth.name')" icon="user" autocomplete="name" :required="true" :value="old('name')" />
        <x-ui.input name="email" type="email" :label="__('auth::auth.email')" icon="envelope" autocomplete="email" :required="true" :value="old('email')" />
        <x-ui.input name="password" type="password" :label="__('auth::auth.password')" icon="lock-closed" autocomplete="new-password" :required="true"
                    :hint="__('auth::auth.password_hint', ['min' => app(\App\Modules\Config\Parameters::class)->get('auth.password.min_length')])" />
        <x-ui.input name="password_confirmation" type="password" :label="__('auth::auth.password_confirmation')" icon="lock-closed" autocomplete="new-password" :required="true" />
        <x-ui.button type="submit" class="w-full">{{ __('auth::auth.register.submit') }}</x-ui.button>
    </form>

    <a href="{{ route('login') }}" class="mt-4 inline-flex min-h-11 items-center rounded text-sm font-semibold text-royal underline-offset-2 hover:underline">{{ __('auth::auth.back_to_login') }}</a>
</x-layouts.guest>
