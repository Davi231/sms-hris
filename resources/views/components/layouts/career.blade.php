@props([
    'title' => null,
    'hero' => false,      // tampilkan hero navy (halaman beranda/lowongan)
    'heroTitle' => null,
    'heroText' => null,
])

{{-- Layout Career: navbar putih + hero navy opsional. Menu dari PRD J (5 item); tombol Masuk = akses akun. --}}
<x-layouts.document :title="$title" body-class="flex min-h-screen flex-col">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-white focus:px-4 focus:py-2 focus:shadow-raised">
        {{ __('common.actions.skip_to_content') }}
    </a>

    <header x-data="{ open: false }" x-on:keydown.escape.window="open = false" class="sticky top-0 z-30 border-b border-line bg-white">
        <div class="mx-auto flex min-h-16 max-w-6xl items-center gap-3 px-4">
            <x-ui.logo tone="light" />

            <nav aria-label="{{ __('common.nav.main') }}" class="ml-4 hidden md:block">
                <ul class="flex items-center gap-1">
                    @foreach (config('navigation.career') as $item)
                        <li><x-nav.item portal="career" :item="$item" variant="top" /></li>
                    @endforeach
                </ul>
            </nav>

            <div class="ml-auto flex items-center gap-2">
                <x-locale-switcher portal="career" />
                {{-- Pembungkus yang menyembunyikan: kelas "hidden" pada tombol kalah oleh inline-flex --}}
                <div class="hidden sm:block">@guest<x-ui.button :href="route('login')" size="sm">{{ __('common.actions.sign_in') }}</x-ui.button>@else<form method="POST" action="{{ route('logout') }}">@csrf<x-ui.button type="submit" variant="secondary" size="sm">{{ __('auth::auth.logout') }}</x-ui.button></form>@endguest</div>
                <button type="button" x-on:click="open = ! open" aria-controls="career-menu" x-bind:aria-expanded="open.toString()"
                        class="grid min-h-11 min-w-11 place-items-center rounded-control text-navy hover:bg-light md:hidden"
                        aria-label="{{ __('common.actions.open_menu') }}">
                    <x-ui.icon name="bars-3" class="size-6" x-show="! open" />
                    <x-ui.icon name="x-mark" class="size-6" x-cloak x-show="open" />
                </button>
            </div>
        </div>

        <nav id="career-menu" x-cloak x-show="open" x-collapse aria-label="{{ __('common.nav.main') }}" class="border-t border-line md:hidden">
            <ul class="mx-auto max-w-6xl space-y-1 px-4 py-3">
                @foreach (config('navigation.career') as $item)
                    <li><x-nav.item portal="career" :item="$item" variant="top" /></li>
                @endforeach
                <li class="pt-1 sm:hidden">@guest<x-ui.button :href="route('login')" class="w-full">{{ __('common.actions.sign_in') }}</x-ui.button>@else<form method="POST" action="{{ route('logout') }}">@csrf<x-ui.button type="submit" variant="secondary" class="w-full">{{ __('auth::auth.logout') }}</x-ui.button></form>@endguest</li>
            </ul>
        </nav>
    </header>

    @if ($hero)
        <section aria-labelledby="hero-title" class="on-dark relative overflow-hidden bg-hero text-white">
            <x-ui.wave class="-bottom-6 right-0 h-28 w-full opacity-90 md:w-3/5" />
            <div class="relative mx-auto grid max-w-6xl items-center gap-8 px-4 pb-24 pt-10 md:grid-cols-2 md:pb-28 md:pt-14">
                <div>
                    <h1 id="hero-title" class="font-display text-3xl font-extrabold leading-tight sm:text-4xl">{{ $heroTitle }}</h1>
                    <p class="mt-3 max-w-prose text-on-navy">{{ $heroText }}</p>
                    <form role="search" method="GET" action="{{ route('career.public.jobs') }}" class="mt-6">
                        <div class="flex gap-2 rounded-card bg-white p-1.5 shadow-raised">
                            <label for="hero-search" class="sr-only">{{ __('common.ui.job_search') }}</label>
                            <input id="hero-search" name="q" type="search" value="{{ request()->string('q') }}" placeholder="{{ __('common.ui.job_search_placeholder') }}"
                                   class="min-h-11 min-w-0 flex-1 rounded-control bg-transparent px-3 text-base text-navy placeholder:text-muted sm:text-sm">
                            <x-ui.button type="submit" variant="accent" icon="magnifying-glass">{{ __('common.ui.search') }}</x-ui.button>
                        </div>
                    </form>
                </div>
                {{-- TODO-ASSET: foto tim profesional (lihat moodboard). Placeholder bertanda sampai aset dari client ada. --}}
                <div class="hidden aspect-[4/3] place-items-center rounded-card bg-white/10 text-on-navy md:grid" aria-hidden="true">
                    <x-ui.icon name="users" class="size-16" />
                </div>
            </div>
        </section>
    @endif

    <main id="content" class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:py-8">
        @if ($title && ! $hero)
            <h1 class="mb-4 font-display text-2xl font-extrabold sm:text-3xl">{{ $title }}</h1>
        @endif
        {{ $slot }}
    </main>

    <footer class="border-t border-line bg-white px-4 py-5 text-center text-sm text-muted">
        {{ __('common.app.company') }}
    </footer>
</x-layouts.document>
