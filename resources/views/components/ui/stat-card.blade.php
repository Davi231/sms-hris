@props([
    'label',
    'value' => null,      // string siap tampil (mis. "1.250"); null = belum tersedia, BUKAN nol
    'icon' => null,
    'trend' => null,      // mis. "5,2%"
    'direction' => null,  // up | down | flat
])

@php
    $trendClass = match ($direction) {
        'up' => 'text-approved',
        'down' => 'text-danger',
        default => 'text-muted',
    };
    $trendIcon = match ($direction) {
        'up' => 'arrow-trending-up',
        'down' => 'arrow-trending-down',
        default => 'minus',
    };
@endphp

<x-ui.card {{ $attributes }}>
    <div class="flex items-start gap-3">
        @if ($icon)
            <span class="grid size-11 shrink-0 place-items-center rounded-control bg-light text-royal">
                <x-ui.icon :name="$icon" class="size-6" />
            </span>
        @endif
        <div class="min-w-0">
            <p class="text-sm text-muted">{{ $label }}</p>
            @if ($value === null)
                <p class="mt-0.5 text-base font-semibold text-muted">{{ __('common.ui.unavailable') }}</p>
            @else
                <p class="mt-0.5 font-display text-2xl font-extrabold tabular-nums">{{ $value }}</p>
            @endif
            @if ($value !== null && $trend !== null && $direction !== null)
                <p class="mt-1 flex items-center gap-1 text-sm font-semibold tabular-nums {{ $trendClass }}">
                    <x-ui.icon :name="$trendIcon" class="size-4" />
                    <span class="sr-only">{{ __('common.ui.trend_'.$direction) }}</span>
                    {{ $trend }}
                </p>
            @endif
        </div>
    </div>
</x-ui.card>
