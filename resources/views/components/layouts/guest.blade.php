@props(['title' => null])

{{-- Layout tamu (auth): dua panel. Kiri = dekorasi navy (hanya >= lg), kanan = formulir. --}}
<x-layouts.document :title="$title">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-white focus:px-4 focus:py-2 focus:shadow-raised">
        {{ __('common.actions.skip_to_content') }}
    </a>
    <div class="min-h-screen lg:grid lg:grid-cols-[5fr_6fr]">
        <aside class="on-dark relative hidden overflow-hidden bg-hero p-10 text-white lg:flex lg:flex-col lg:justify-between" aria-hidden="true">
            <x-ui.wave class="-bottom-8 left-0 h-40 w-full opacity-90" />
            <x-ui.logo size="lg" />
            {{-- TODO-ASSET: foto gedung/tim (lihat moodboard) sebagai latar panel ini --}}
            <div class="relative max-w-sm">
                <p class="font-display text-3xl font-extrabold leading-tight">{{ __('common.app.name') }}</p>
                <p class="mt-2 text-on-navy">{{ __('common.app.tagline') }}</p>
            </div>
            <span></span>
        </aside>

        <main id="content" class="flex min-h-screen flex-col px-4 py-5 sm:px-8">
            <div class="flex items-center justify-between gap-3">
                <x-ui.logo tone="light" class="lg:invisible" />
                <x-locale-switcher portal="guest" />
            </div>
            <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-8">
                {{ $slot }}
            </div>
            <p class="text-center text-sm text-muted">{{ __('common.app.company') }}</p>
        </main>
    </div>
</x-layouts.document>
