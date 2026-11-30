@props(['size' => 'md', 'tone' => 'dark', 'brand' => 'product']) {{-- tone: dark (teks putih, di atas navy) | light (teks navy). brand: product (nama aplikasi di atas) | company (nama perusahaan di atas, nama aplikasi beraksen) --}}

@php
    $mark = $size === 'lg' ? 'size-14 text-xl' : 'size-10 text-base';
    $textColor = $tone === 'dark' ? 'text-white' : 'text-navy';
    $subColor = $tone === 'dark' ? 'text-on-navy' : 'text-muted';
@endphp

{{-- TODO-ASSET: ganti dengan logo asli SMS (public/brand/). Jangan menggambar ulang logo.
     Sementara: monogram teks sebagai penanda posisi. --}}
<div {{ $attributes->class('flex items-center gap-3') }}>
    <span class="grid shrink-0 place-items-center rounded-control bg-white font-display font-extrabold text-navy shadow-soft ring-2 ring-accent {{ $mark }}" aria-hidden="true">SMS</span>
    <span class="min-w-0 leading-tight {{ $textColor }}">
        @if ($brand === 'company')
            <span class="block font-display text-sm font-extrabold uppercase break-words">{{ __('common.app.company') }}</span>
            <span class="block text-xs font-bold {{ $tone === 'dark' ? 'text-accent' : 'text-muted' }}">{{ __('common.app.name') }}</span>
        @else
            <span class="block font-display text-base font-extrabold">{{ __('common.app.name') }}</span>
            <span class="block text-xs {{ $subColor }}">{{ __('common.app.company') }}</span>
        @endif
    </span>
</div>
