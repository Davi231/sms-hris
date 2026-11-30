<x-layouts.guest :title="__('auth::auth.no_access_title')">
    <x-ui.empty-state as="h1" icon="lock-closed" :title="__('auth::auth.no_access_title')" :description="__('auth::auth.no_access_body')">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-ui.button type="submit" variant="secondary">{{ __('auth::auth.logout') }}</x-ui.button>
        </form>
    </x-ui.empty-state>
</x-layouts.guest>
