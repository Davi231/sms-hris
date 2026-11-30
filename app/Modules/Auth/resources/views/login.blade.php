<x-layouts.guest :title="__('auth::auth.login_title')">
    <h1 class="font-display text-3xl font-extrabold leading-tight">{{ __('auth::auth.welcome') }}</h1>
    <p class="mb-6 mt-1 text-muted">{{ __('auth::auth.login_subtitle') }}</p>

    @include('auth::partials.status')

    {{-- Ringkasan error: pesan umum, tidak membocorkan apakah akun ada. --}}
    @if ($errors->has('identity'))
        <x-ui.alert class="mb-4" :title="__('auth::auth.failed_title')">{{ $errors->first('identity') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <x-ui.input name="identity" :label="__('auth::auth.identity')" icon="user" autocomplete="username" :error="false"
                    :placeholder="__('auth::auth.identity_placeholder')" :value="old('identity')" :required="true" />
        <x-ui.input name="password" type="password" :label="__('auth::auth.password')" icon="lock-closed" autocomplete="current-password" :error="false" :required="true" />

        <div class="flex flex-wrap items-center justify-between gap-x-4">
            <x-ui.checkbox name="remember" :label="__('auth::auth.remember')" wrapper-class="w-auto" />
            <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center rounded text-sm font-semibold text-royal underline-offset-2 hover:underline">{{ __('auth::auth.forgot_password') }}</a>
        </div>

        <x-ui.button type="submit" class="w-full">{{ __('auth::auth.sign_in') }}</x-ui.button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        {{ __('auth::auth.no_account') }}
        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded font-semibold text-royal underline-offset-2 hover:underline">{{ __('auth::auth.register_link') }}</a>
    </p>
</x-layouts.guest>
