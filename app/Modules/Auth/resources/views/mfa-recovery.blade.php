<x-layouts.guest :title="__('auth::auth.mfa.recovery_title')">
    <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.mfa.recovery_title') }}</h1>
    <p class="mb-4 mt-1 text-muted">{{ __('auth::auth.mfa.recovery_note') }}</p>

    <ul class="mb-6 grid grid-cols-2 gap-2 font-mono text-sm tabular-nums">
        @foreach ($codes as $code)
            <li class="rounded-control bg-light px-3 py-2">{{ $code }}</li>
        @endforeach
    </ul>

    <x-ui.button :href="$home" class="w-full" :arrow="true">{{ __('auth::auth.mfa.continue') }}</x-ui.button>
</x-layouts.guest>
