@props([
    'title' => null,
    'description' => null,
    'breadcrumbs' => [],
    'userName' => null, // contoh/preview; default: pengguna login
    'userRole' => null, // TODO-RBAC: nama role dari modul RBAC
])

@php
    $name = $userName ?? auth()->user()?->name;
    $initials = $name ? collect(preg_split('/\s+/', trim($name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') : null;
@endphp

{{-- Layout Management: sidebar navy (collapsible) + topbar. Menu dari PRD bagian J (12 item). --}}
<x-layouts.document :title="$title">
    <div x-data="{ open: false, desktop: true, collapsed: $persist(false).as('sms-sidebar-collapsed') }"
         x-init="const mq = window.matchMedia('(min-width: 1024px)'); desktop = mq.matches; mq.addEventListener('change', (e) => { desktop = e.matches; if (desktop) open = false })"
         x-on:keydown.escape.window="open = false"
         class="min-h-screen lg:flex">
        <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-white focus:px-4 focus:py-2 focus:shadow-raised">
            {{ __('common.actions.skip_to_content') }}
        </a>

        <div x-cloak x-show="open" x-transition.opacity x-on:click="open = false" class="fixed inset-0 z-30 bg-navy/60 lg:hidden"></div>

        <aside id="sidebar" x-bind:inert="! desktop && ! open" x-trap.noscroll="open && ! desktop"
               x-bind:class="{ 'translate-x-0': open, 'lg:w-20': collapsed, 'lg:w-64': ! collapsed }"
               class="on-dark fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-navy text-white shadow-raised transition-[transform,width] duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:shadow-none">
            <div class="flex min-h-16 items-center justify-between gap-2 px-4 pt-3">
                <div x-bind:class="{ 'lg:hidden': collapsed }"><x-ui.logo /></div>
                <button type="button" x-on:click="open = false" x-show="! desktop" class="grid min-h-11 min-w-11 place-items-center rounded-control hover:bg-white/10"
                        aria-label="{{ __('common.actions.close_menu') }}">
                    <x-ui.icon name="x-mark" class="size-6" />
                </button>
            </div>

            <nav aria-label="{{ __('common.nav.main') }}" class="mt-4 flex-1 overflow-y-auto px-3 pb-4">
                <ul class="space-y-1">
                    @foreach (\App\Support\Scope\Access::menu(config('navigation.management')) as $item)
                        <li><x-nav.item portal="management" :item="$item" variant="sidebar" /></li>
                    @endforeach
                </ul>
            </nav>

            <div class="hidden border-t border-white/10 p-3 lg:block">
                <button type="button" x-on:click="collapsed = ! collapsed" x-bind:aria-expanded="(! collapsed).toString()"
                        class="flex min-h-11 w-full items-center gap-3 rounded-control px-3 text-sm font-medium text-on-navy hover:bg-white/10 hover:text-white">
                    <x-ui.icon name="chevron-double-left" x-bind:class="{ 'rotate-180': collapsed }" class="size-5 transition-transform" />
                    <span x-bind:class="{ 'lg:sr-only': collapsed }">{{ __('common.actions.collapse_menu') }}</span>
                </button>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-20 flex min-h-16 items-center gap-2 border-b border-line bg-white px-3 sm:gap-3 sm:px-5">
                <button type="button" x-on:click="open = true" x-show="! desktop" aria-controls="sidebar" x-bind:aria-expanded="open.toString()"
                        class="grid min-h-11 min-w-11 place-items-center rounded-control text-navy hover:bg-light"
                        aria-label="{{ __('common.actions.open_menu') }}">
                    <x-ui.icon name="bars-3" class="size-6" />
                </button>

                {{-- TODO-DASH: pencarian global belum tersedia; dinonaktifkan sampai modulnya ada --}}
                <form role="search" class="relative hidden max-w-md flex-1 md:block" title="{{ __('common.nav.coming_soon') }}">
                    <label for="global-search" class="sr-only">{{ __('common.ui.search') }}</label>
                    <x-ui.icon name="magnifying-glass" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                    <input id="global-search" type="search" disabled placeholder="{{ __('common.ui.search_global_placeholder') }}"
                           class="min-h-11 w-full rounded-pill border border-line bg-surface pl-10 pr-4 text-sm placeholder:text-muted disabled:cursor-not-allowed">
                </form>

                <div class="ml-auto flex items-center gap-1 sm:gap-2">
                    <x-nav.bell />
                    <x-locale-switcher portal="management" />
                    @if ($name)
                        {{-- Chip pengguna membuka menu akun: Profil dan Keluar. --}}
                        <div x-data="{ menu: false }" x-on:keydown.escape="menu = false" x-on:click.outside="menu = false" class="relative">
                            <button type="button" x-on:click="menu = ! menu" x-bind:aria-expanded="menu.toString()" aria-expanded="false" aria-controls="user-menu"
                                    class="flex min-h-11 min-w-11 items-center gap-2.5 rounded-control pl-1 text-left hover:bg-light sm:pl-2 sm:pr-1">
                                {{-- TODO-ASSET: foto profil; sementara inisial --}}
                                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-light text-sm font-bold text-royal" aria-hidden="true">{{ $initials }}</span>
                                <span class="sr-only lg:not-sr-only lg:block lg:max-w-40 lg:leading-tight">
                                    <span class="block truncate text-sm font-semibold">{{ $name }}</span>
                                    @if ($userRole) <span class="block truncate text-xs text-muted">{{ $userRole }}</span> @endif
                                </span>
                                <x-ui.icon name="chevron-down" class="hidden size-4 text-muted sm:block" />
                            </button>
                            @auth
                                <div id="user-menu" x-cloak x-show="menu" x-transition.opacity class="absolute right-0 top-full z-30 mt-2 w-56 rounded-card border border-line bg-white p-2 shadow-raised">
                                    <p class="truncate px-3 py-2 text-sm font-semibold lg:hidden">{{ $name }}</p>
                                    <a href="{{ route('profile.edit') }}" class="flex min-h-11 items-center gap-2 rounded-control px-3 text-sm font-medium hover:bg-light"><x-ui.icon name="user" class="size-5" />{{ __('auth::auth.profile.title') }}</a>
                                    <form method="POST" action="{{ route('logout') }}">@csrf
                                        <button type="submit" class="flex min-h-11 w-full items-center gap-2 rounded-control px-3 text-sm font-medium hover:bg-light"><x-ui.icon name="arrow-right-start-on-rectangle" class="size-5" />{{ __('auth::auth.logout') }}</button>
                                    </form>
                                </div>
                            @endauth
                        </div>
                    @endif
                </div>
            </header>

            <main id="content" class="mx-auto w-full max-w-screen-2xl p-4 sm:p-6 lg:p-8">
                @if ($title)
                    <x-ui.page-header :title="$title" :description="$description" :breadcrumbs="$breadcrumbs">
                        @isset($actions) <x-slot:actions>{{ $actions }}</x-slot:actions> @endisset
                    </x-ui.page-header>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.document>
