@props(['portal', 'item', 'variant' => 'sidebar']) {{-- sidebar | bottom | top --}}

@php
    $label = __("common.nav.{$portal}.{$item['key']}");
    $enabled = ! empty($item['route']);
    $current = $enabled && request()->routeIs($item['active'] ?? $item['route'].'*');

    $base = match ($variant) {
        'sidebar' => 'relative flex min-h-11 items-center gap-3 rounded-control px-3 text-sm font-medium transition',
        'bottom' => 'group flex min-h-16 min-w-11 flex-1 flex-col items-center justify-center gap-1 px-1 py-2 text-xs font-medium',
        'top' => 'flex min-h-11 shrink-0 items-center gap-2 rounded-control px-3 text-sm font-medium transition',
    };

    // Item aktif sidebar: latar royal + penanda aksen (tidak hanya warna: aria-current + batang).
    $tone = match ($variant) {
        'sidebar' => $current
            ? 'bg-royal text-white before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-pill before:bg-accent'
            : 'text-on-navy hover:bg-white/10 hover:text-white',
        'bottom' => $current ? 'font-semibold text-royal' : 'text-muted',
        'top' => $current ? 'bg-light text-royal' : 'text-navy hover:bg-light',
    };

    $iconClass = $variant === 'bottom' ? 'size-6' : 'size-5';
@endphp

@if ($enabled)
    <a href="{{ route($item['route']) }}" class="{{ $base }} {{ $tone }}" @if ($variant === 'bottom') data-bottom-item="{{ $item['key'] }}" @endif @if ($current) aria-current="page" @endif>
        <x-ui.icon :name="$item['icon']" :class="$iconClass.($variant === 'bottom' && $current ? ' text-bright' : '')" />
        <span @if ($variant === 'sidebar') x-bind:class="{ 'lg:sr-only': collapsed }" @endif>{{ $label }}</span>
        {{-- Penanda aktif: titik di bawah label (selain warna: aria-current dan huruf tebal). --}}
        @if ($variant === 'bottom')<span @class(['size-1.5 rounded-full', 'bg-bright' => $current]) aria-hidden="true"></span>@endif
    </a>
@else
    {{-- Modul belum ada: tampil nonaktif, bukan tautan. --}}
    <span class="{{ $base }} {{ $tone }} cursor-not-allowed opacity-60" aria-disabled="true" @if ($variant === 'bottom') data-bottom-item="{{ $item['key'] }}" @endif
          title="{{ __('common.nav.coming_soon') }}">
        <x-ui.icon :name="$item['icon']" :class="$iconClass" />
        <span @if ($variant === 'sidebar') x-bind:class="{ 'lg:sr-only': collapsed }" @endif>{{ $label }}</span>
        @if ($variant === 'bottom')<span class="size-1.5" aria-hidden="true"></span>@endif
    </span>
@endif
