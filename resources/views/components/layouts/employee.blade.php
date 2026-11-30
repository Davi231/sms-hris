@props(['title' => null, 'overlap' => false])

{{-- Portal Employee dikunci tampilan ponsel (CLAUDE.md; acuan docs/design/employee-mobile.png): kolom 430 px, di layar lebar tampil sebagai
     bingkai di atas navy; menu bawah mengambang 4 item (PRD J: Home, Activity, Inbox, Profile).
     Slot "hero" (opsional) = sapaan di dalam header; $overlap = kartu pertama menumpuk lengkung header. --}}
<x-layouts.document :title="$title" body-class="md:bg-navy" viewport-fit="cover">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-white focus:px-4 focus:py-2 focus:shadow-raised">
        {{ __('common.actions.skip_to_content') }}
    </a>

    <div class="phone-app mx-auto flex min-h-dvh w-full max-w-[430px] flex-col bg-surface md:my-6 md:min-h-[calc(100dvh-3rem)] md:rounded-[2.5rem] md:shadow-raised md:ring-8 md:ring-white/10">
        <header @class(['on-dark rounded-b-[2.5rem] bg-hero px-5 pt-[calc(1.25rem+env(safe-area-inset-top))] text-white md:rounded-t-[2.5rem]', 'pb-20' => isset($hero) && $overlap, 'pb-6' => ! (isset($hero) && $overlap)])>
            <div class="flex items-center justify-between gap-2">
                <x-ui.logo brand="company" class="min-w-0" />
                <div class="flex shrink-0 items-center gap-1">
                    <x-locale-switcher portal="employee" tone="dark" />
                    <x-nav.bell tone="dark" :dot="true" />
                </div>
            </div>
            @isset($hero){{ $hero }}@endisset
        </header>

        <main id="content" @class(['relative flex-1 px-4 pb-[calc(7.5rem+env(safe-area-inset-bottom))]', '-mt-14' => isset($hero) && $overlap, 'pt-5' => ! (isset($hero) && $overlap)])>
            @if ($title && ! isset($hero))
                <h1 class="mb-4 font-display text-2xl font-extrabold">{{ $title }}</h1>
            @endif
            {{ $slot }}
        </main>
    </div>

    <nav aria-label="{{ __('common.nav.main') }}" class="pointer-events-none fixed inset-x-0 bottom-0 z-20 md:bottom-6">
        <ul class="pointer-events-auto mx-auto flex max-w-[430px] rounded-t-3xl bg-white px-2 pb-[env(safe-area-inset-bottom)] shadow-raised md:rounded-b-[2.5rem]">
            @foreach (config('navigation.employee_bottom') as $item)
                <li class="flex flex-1"><x-nav.item portal="employee" :item="$item" variant="bottom" /></li>
            @endforeach
        </ul>
    </nav>
</x-layouts.document>
