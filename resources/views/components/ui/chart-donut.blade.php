@props([
    'title',            // judul grafik (aria-label)
    'segments' => [],   // [['label' => 'Facility', 'value' => 450], ...]; kosong = belum tersedia
    'centerLabel' => null, // teks kecil di tengah, mis. "Karyawan"
])

@php
    // Nama kelas ditulis utuh agar terbaca Tailwind (tidak boleh disusun dinamis).
    $palette = ['royal' => 'bg-royal', 'accent' => 'bg-accent', 'bright' => 'bg-bright', 'soft' => 'bg-soft', 'navy' => 'bg-navy', 'accent-soft' => 'bg-accent-soft'];
    $tones = array_keys($palette);
    $total = collect($segments)->sum('value');
    $items = collect($segments)->values()->map(fn ($s, $i) => $s + [
        'tone' => $tones[$i % count($tones)],
        'percent' => $total > 0 ? round($s['value'] / $total * 100, 1) : 0,
    ]);
    $config = [
        'labels' => $items->pluck('label'),
        'values' => $items->pluck('value'),
        'tones' => $items->pluck('tone'),
    ];
@endphp

{{-- Donut (Chart.js). Legenda berupa teks + angka, jadi data tidak hanya ada di kanvas. --}}
@if ($items->isEmpty() || $total <= 0)
    <x-ui.empty-state :title="__('common.ui.unavailable')" :description="__('common.ui.chart_unavailable')" icon="chart-pie" />
@else
    <div {{ $attributes->class('flex flex-wrap items-center gap-6') }} x-data="chartDonut(@js($config))">
        <div class="relative size-44 shrink-0">
            <canvas x-ref="canvas" role="img" aria-label="{{ $title }}"></canvas>
            <div class="pointer-events-none absolute inset-0 grid place-items-center text-center">
                <div>
                    <p class="font-display text-xl font-extrabold tabular-nums">{{ number_format($total, 0, ',', '.') }}</p>
                    @if ($centerLabel) <p class="text-xs text-muted">{{ $centerLabel }}</p> @endif
                </div>
            </div>
        </div>
        <ul class="min-w-48 flex-1 space-y-2 text-sm">
            @foreach ($items as $item)
                <li class="flex items-center gap-2">
                    <span class="size-3 shrink-0 rounded-full {{ $palette[$item['tone']] }}" aria-hidden="true"></span>
                    <span class="flex-1">{{ $item['label'] }}</span>
                    <span class="font-semibold tabular-nums">{{ rtrim(rtrim(number_format($item['percent'], 1, ',', '.'), '0'), ',') }}%</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
