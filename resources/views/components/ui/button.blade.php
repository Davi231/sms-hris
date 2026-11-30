@props([
    'variant' => 'primary', // primary | accent | secondary | danger
    'size' => 'md',         // md | sm
    'href' => null,
    'type' => 'button',
    'icon' => null,         // ikon di kiri
    'arrow' => false,       // panah di kanan (primary dan accent)
    'loading' => false,
    'disabled' => false,
])

@php
    $inactive = $disabled || $loading;
    $tag = ($href && ! $inactive) ? 'a' : 'button';

    // Kontras: primary putih/royal 8.56:1; accent navy/accent 6.75:1; danger putih/danger 6.5:1.
    // Teks putih di atas accent atau bright dilarang (DesignTokensTest).
    $variants = [
        'primary' => 'bg-royal text-white hover:bg-navy',
        'accent' => 'bg-accent text-navy hover:brightness-95',
        'secondary' => 'bg-light text-royal hover:bg-line',
        'danger' => 'bg-danger text-white hover:brightness-90',
    ];
    $sizes = ['md' => 'min-h-11 px-5 text-sm', 'sm' => 'min-h-11 px-4 text-sm sm:min-h-9'];

    $extra = $tag === 'a'
        ? ['href' => $href]
        : ['type' => $type, 'disabled' => $inactive ? true : null, 'aria-busy' => $loading ? 'true' : null];
@endphp

<{{ $tag }} {{ $attributes->merge($extra)->class([
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-control font-semibold shadow-soft transition',
    'active:translate-y-px',
    $variants[$variant] ?? $variants['primary'],
    $sizes[$size] ?? $sizes['md'],
    'cursor-not-allowed opacity-60 shadow-none' => $inactive,
]) }}>
    @if ($loading)
        <x-ui.spinner />
        <span class="sr-only">{{ __('common.ui.loading') }}</span>
    @elseif ($icon)
        <x-ui.icon :name="$icon" class="size-4 shrink-0" />
    @endif
    <span>{{ $slot }}</span>
    @if ($arrow && ! $loading)
        <x-ui.icon name="arrow-right" class="size-4 shrink-0" />
    @endif
</{{ $tag }}>
