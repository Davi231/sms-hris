@props([
    'title',
    'labels' => [],   // sumbu X, mis. hari
    'values' => [],   // angka; null = data hilang (celah, BUKAN nol)
    'seriesLabel' => null,
    'unit' => '%',
    'min' => null,
    'max' => null,
])

@php
    $hasData = collect($values)->contains(fn ($v) => $v !== null);
    $config = ['labels' => $labels, 'values' => $values, 'seriesLabel' => $seriesLabel ?? $title, 'unit' => $unit, 'min' => $min, 'max' => $max];
@endphp

{{-- Grafik garis (Chart.js). Data tabel tersedia untuk pembaca layar. --}}
@if (! $hasData)
    <x-ui.empty-state :title="__('common.ui.unavailable')" :description="__('common.ui.chart_unavailable')" icon="chart-bar" />
@else
    <div {{ $attributes }} x-data="chartLine(@js($config))">
        <div class="relative h-56 w-full">
            <canvas x-ref="canvas" role="img" aria-label="{{ $title }}"></canvas>
        </div>
        <table class="sr-only">
            <caption>{{ $title }}</caption>
            <tbody>
                @foreach ($labels as $i => $label)
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        <td>{{ ($values[$i] ?? null) === null ? __('common.ui.unavailable') : $values[$i].$unit }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
