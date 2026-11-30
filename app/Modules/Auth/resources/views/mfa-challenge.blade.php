<x-layouts.guest :title="__('auth::auth.mfa.title')">
    <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.mfa.title') }}</h1>
    <p class="mb-6 mt-1 text-muted">{{ __('auth::auth.mfa.subtitle') }}</p>

    <form method="POST" action="{{ route('mfa.verify') }}" class="space-y-4">
        @csrf
        {{-- Kode tidak pernah dikembalikan ke formulir (tanpa old input). --}}
        <x-ui.input name="code" :label="__('auth::auth.mfa.code')" icon="shield-check" autocomplete="one-time-code" inputmode="numeric" :required="true"
                    :hint="__('auth::auth.mfa.code_hint')" />
        <x-ui.button type="submit" class="w-full">{{ __('auth::auth.mfa.submit') }}</x-ui.button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-2">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center rounded text-sm font-semibold text-royal underline-offset-2 hover:underline">{{ __('auth::auth.back_to_login') }}</button>
    </form>
</x-layouts.guest>
