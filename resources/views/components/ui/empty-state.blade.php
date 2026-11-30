@props([
    'variant' => 'no-data', // no-data (belum ada data) | no-results (filter tanpa hasil)
    'title' => null,
    'description' => null,
    'icon' => null,
    'as' => 'p', // tingkat judul: 'h1' bila ini isi utama halaman (galat, tanpa akses)
])

@php
    $filtered = $variant === 'no-results';
    $icon ??= $filtered ? 'magnifying-glass' : 'inbox';
    $title ??= __($filtered ? 'common.ui.empty_no_results_title' : 'common.ui.empty_no_data_title');
    $description ??= __($filtered ? 'common.ui.empty_no_results_body' : 'common.ui.empty_no_data_body');
@endphp

{{-- Dua keadaan berbeda: belum ada data vs filter tanpa hasil. Slot = aksi (buat data / reset filter). --}}
<div {{ $attributes->class('flex flex-col items-center gap-3 px-4 py-10 text-center') }}>
    <span class="grid size-14 place-items-center rounded-full bg-light text-royal">
        <x-ui.icon :name="$icon" class="size-7" />
    </span>
    <div class="max-w-sm">
        <{{ $as }} class="font-display text-base font-bold">{{ $title }}</{{ $as }}>
        <p class="mt-1 text-sm text-muted">{{ $description }}</p>
    </div>
    @if (trim((string) $slot) !== '')
        <div class="mt-1">{{ $slot }}</div>
    @endif
</div>
