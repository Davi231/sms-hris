@props(['title' => null])

{{-- Layout portal Klien (P2): bilah atas sederhana, tanpa menu internal. --}}
<x-layouts.document :title="$title" body-class="flex min-h-screen flex-col">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-white focus:px-4 focus:py-2 focus:shadow-raised">{{ __('common.actions.skip_to_content') }}</a>
    <header class="sticky top-0 z-30 border-b border-line bg-white">
        <div class="mx-auto flex min-h-16 max-w-5xl flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2">
            <x-ui.logo tone="light" />
            <nav aria-label="{{ __('common.nav.main') }}" class="order-last flex w-full items-center gap-5 sm:order-none sm:w-auto">
                <a href="{{ route('cpt.home') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('common.portals.client') }}</a>
                <a href="{{ route('guide.client.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-royal"><x-ui.icon name="book-open" class="size-4" />{{ __('common.nav.management.guide') }}</a>
            </nav>
            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <x-locale-switcher portal="client" />
                <a href="{{ route('profile.edit') }}" class="grid min-h-11 min-w-11 place-items-center rounded-control text-navy hover:bg-light" aria-label="{{ __('auth::auth.profile.title') }}"><x-ui.icon name="user" class="size-5" /></a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-control bg-light px-3 text-sm font-semibold text-royal hover:bg-white"><x-ui.icon name="arrow-right-start-on-rectangle" class="size-5" /><span class="sr-only sm:not-sr-only">{{ __('auth::auth.logout') }}</span></button></form>
            </div>
        </div>
    </header>
    <main id="content" class="mx-auto w-full max-w-5xl flex-1 px-4 py-6">
        @if ($title)<h1 class="mb-4 font-display text-2xl font-extrabold">{{ $title }}</h1>@endif
        {{ $slot }}
    </main>
    <footer class="border-t border-line bg-white px-4 py-5 text-center text-sm text-muted">{{ __('common.app.company') }}</footer>
</x-layouts.document>
