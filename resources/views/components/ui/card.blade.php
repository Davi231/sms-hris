@props([
    'title' => null,
    'href' => null,
    'tone' => 'default', // default | hero (gradasi navy -> royal, teks putih)
    'padded' => true,
])

@php
    $tag = $href ? 'a' : 'div';
    $hero = $tone === 'hero';
@endphp

{{-- Kartu: rounded-2xl, bayangan lembut. Dengan href jadi tautan yang bisa difokus. --}}
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class([
    'block rounded-card shadow-soft',
    'bg-white text-navy' => ! $hero,
    'bg-hero on-dark text-white' => $hero,
    'transition hover:shadow-raised' => $href,
    'p-4 sm:p-5' => $padded,
]) }}>
    @if ($title || isset($actions))
        <div class="mb-3 flex items-center justify-between gap-3">
            @if ($title)
                <h2 class="font-display text-base font-bold">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    {{ $slot }}
</{{ $tag }}>
