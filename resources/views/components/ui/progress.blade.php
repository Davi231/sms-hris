@props([
    'label',
    'value' => null, // 0-100; null = belum tersedia
    'showValue' => true,
])

@php $pct = $value === null ? null : max(0, min(100, (int) $value)); @endphp

{{-- Progres: nilai selalu ditulis sebagai teks (isi oranye hanya 2.4:1 di atas putih, jadi warna bukan satu-satunya penanda). --}}
<div {{ $attributes->class('w-full') }}>
    <div class="mb-1.5 flex items-baseline justify-between gap-3 text-sm">
        <span class="font-medium">{{ $label }}</span>
        @if ($showValue)
            <span class="font-semibold tabular-nums {{ $pct === null ? 'text-muted' : '' }}">
                {{ $pct === null ? __('common.ui.unavailable') : $pct.'%' }}
            </span>
        @endif
    </div>
    <div class="h-2.5 overflow-hidden rounded-pill bg-light"
         role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100"
         @if ($pct !== null) aria-valuenow="{{ $pct }}" @else aria-valuetext="{{ __('common.ui.unavailable') }}" @endif>
        @if ($pct !== null)
            <div class="h-full rounded-pill bg-accent transition-[width]" style="width: {{ $pct }}%"></div>
        @endif
    </div>
</div>
