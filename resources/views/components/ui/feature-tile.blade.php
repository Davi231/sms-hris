@props([
    'label',
    'icon',
    'href' => null,     // null = modul belum ada: tampil nonaktif
    'active' => false,  // ubin sorotan (gradasi navy), mis. Absensi
    'tone' => 'white',  // white | light (ubin tidak aktif)
    'badge' => null,
])

@php $enabled = filled($href); @endphp

{{-- Ubin menu cepat Employee: kotak ikon membulat dengan label di bawahnya. Target sentuh >= 44 px; ikon + teks. --}}
<{{ $enabled ? 'a' : 'span' }}
    @if ($enabled) href="{{ $href }}" @else aria-disabled="true" title="{{ __('common.nav.coming_soon') }}" @endif
    {{ $attributes->class(['relative flex min-h-24 w-full flex-col items-center gap-2 text-center text-xs font-semibold leading-tight text-navy', 'cursor-not-allowed opacity-60' => ! $enabled]) }}
    @if ($active) data-highlight @endif>
    <span @class([
        'grid size-16 place-items-center rounded-2xl shadow-soft transition',
        'on-dark bg-hero text-white' => $active,
        'bg-white text-royal' => ! $active && $tone === 'white',
        'bg-light text-bright' => ! $active && $tone === 'light',
    ])>
        <x-ui.icon :name="$icon" class="size-7" />
    </span>
    <span class="max-w-full break-words px-0.5">{{ $label }}</span>
    @if ($badge)
        <span class="absolute right-1 top-0 grid min-w-5 place-items-center rounded-pill bg-accent px-1 text-xs font-bold tabular-nums text-navy">{{ $badge }}</span>
    @endif
</{{ $enabled ? 'a' : 'span' }}>
