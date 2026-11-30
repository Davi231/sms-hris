@props(['name', 'solid' => false])

{{-- Heroicons lewat blade-heroicons. Dekoratif secara default (aria-hidden). --}}
<x-dynamic-component :component="($solid ? 'heroicon-s-' : 'heroicon-o-').$name"
                     {{ $attributes->merge(['class' => 'size-5 shrink-0', 'aria-hidden' => 'true']) }} />
