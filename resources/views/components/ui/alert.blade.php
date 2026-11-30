@props([
    'variant' => 'error', // error | success | info
    'title' => null,
    'reference' => null,  // ID referensi (error) atau ID transaksi (success)
])

@php
    $styles = [
        'error' => ['bg-danger-bg text-danger', 'exclamation-circle', 'alert'],
        'success' => ['bg-approved-bg text-approved', 'check-circle', 'status'],
        'info' => ['bg-light text-royal', 'information-circle', 'status'],
    ];
    [$classes, $icon, $role] = $styles[$variant] ?? $styles['error'];
@endphp

{{-- Ringkasan error / sukses. Error menampilkan ID referensi; sukses menampilkan ID transaksi. --}}
<div role="{{ $role }}" {{ $attributes->class(['flex items-start gap-3 rounded-control p-3.5 text-sm', $classes]) }}>
    <x-ui.icon :name="$icon" class="mt-0.5 size-5" />
    <div class="min-w-0">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="@if ($title) mt-0.5 @endif">{{ $slot }}</div>
        @if ($reference)
            <p class="mt-1 font-mono text-xs tabular-nums">
                {{ __($variant === 'success' ? 'common.ui.transaction_id' : 'common.ui.reference_id', ['id' => $reference]) }}
            </p>
        @endif
    </div>
</div>
