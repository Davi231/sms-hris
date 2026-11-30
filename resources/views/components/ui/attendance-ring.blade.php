@props([
    'value' => null,     // 0-100; null = belum tersedia
    'label' => null,     // teks aksesibel, mis. "Kehadiran bulan ini"
    'tone' => 'dark',    // dark (di atas navy) | light
])

@php
    $r = 52;
    $circumference = 2 * M_PI * $r;
    $pct = $value === null ? null : max(0, min(100, (float) $value));
    $offset = $pct === null ? $circumference : $circumference * (1 - $pct / 100);
    $text = $tone === 'dark' ? 'text-white' : 'text-navy';
    $track = $tone === 'dark' ? 'stroke-white/20' : 'stroke-light';
@endphp

{{-- Cincin kehadiran. Persentase ditulis di tengah sebagai teks. --}}
<div {{ $attributes->class(['relative inline-grid size-28 place-items-center', $text]) }}
     role="img"
     aria-label="{{ trim(($label ? $label.': ' : '').($pct === null ? __('common.ui.unavailable') : rtrim(rtrim(number_format($pct, 1), '0'), '.').'%')) }}">
    <svg viewBox="0 0 120 120" class="absolute inset-0 -rotate-90" aria-hidden="true">
        <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke-width="12" class="{{ $track }}" />
        @if ($pct !== null)
            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke-width="12" stroke-linecap="round"
                    class="stroke-success" stroke-dasharray="{{ $circumference }}" stroke-dashoffset="{{ $offset }}" />
        @endif
    </svg>
    <span class="font-display text-xl font-extrabold tabular-nums">
        {{ $pct === null ? '–' : rtrim(rtrim(number_format($pct, 1), '0'), '.').'%' }}
    </span>
</div>
