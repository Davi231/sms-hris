<x-layouts.guest :title="__('auth::auth.mfa.setup_title')">
    <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.mfa.setup_title') }}</h1>
    <p class="mb-6 mt-1 text-muted">{{ __('auth::auth.mfa.setup_subtitle') }}</p>

    <div class="mb-4 flex justify-center rounded-card bg-white p-3 ring-1 ring-line" role="img" aria-label="{{ __('auth::auth.mfa.qr_alt') }}">
        {!! $enrollment['qr'] !!}
    </div>
    <p class="mb-1 text-sm text-muted">{{ __('auth::auth.mfa.manual') }}</p>
    <p class="mb-5 break-all rounded-control bg-light px-3 py-2 font-mono text-sm tabular-nums">{{ $enrollment['secret'] }}</p>

    <form method="POST" action="{{ route('mfa.confirm') }}" class="space-y-4">
        @csrf
        <x-ui.input name="code" :label="__('auth::auth.mfa.code')" icon="shield-check" autocomplete="one-time-code" inputmode="numeric" :required="true" />
        <x-ui.button type="submit" class="w-full">{{ __('auth::auth.mfa.confirm') }}</x-ui.button>
    </form>
</x-layouts.guest>
