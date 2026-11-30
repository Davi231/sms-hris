<x-layouts.guest :title="__('auth::auth.forgot.title')">
    <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.forgot.title') }}</h1>
    <x-ui.alert variant="info" class="mt-4">{{ __('auth::auth.forgot.body') }}</x-ui.alert>

    <a href="{{ route('login') }}" class="mt-4 inline-flex min-h-11 items-center rounded text-sm font-semibold text-royal underline-offset-2 hover:underline">{{ __('auth::auth.back_to_login') }}</a>
</x-layouts.guest>
