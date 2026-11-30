@props(['wrapperClass' => null, 'label', 'name', 'id' => null, 'hint' => null, 'error' => null, 'disabled' => false])

@php
    $id ??= $name;
    $describedBy = trim(($hint ? "{$id}-hint " : '').($error ? "{$id}-error" : ''));
@endphp

{{-- Saklar on/off. Posisi kenop dan role=switch menyampaikan status, bukan hanya warna. --}}
<x-ui.field :label="$label" :id="$id" :hint="$hint" :error="$error" :inline="true" :class="$wrapperClass">
    <span class="relative inline-flex h-7 w-12 shrink-0">
        <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1"
               @disabled($disabled)
               @if ($error) aria-invalid="true" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               {{ $attributes->class('peer absolute inset-0 z-10 m-0 h-full w-full cursor-pointer appearance-none rounded-pill disabled:cursor-not-allowed') }}>
        <span class="pointer-events-none absolute inset-0 rounded-pill bg-field transition peer-checked:bg-bright peer-hover:brightness-95 peer-disabled:opacity-50 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-bright"></span>
        <span class="pointer-events-none absolute left-1 top-1 size-5 rounded-full bg-white shadow-soft transition-transform peer-checked:translate-x-5 peer-disabled:opacity-80"></span>
    </span>
</x-ui.field>
