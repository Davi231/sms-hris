{{-- Kebijakan lokasi satu versi. Gambar skema (bukan peta): koordinat hanya terkirim ke pihak luar bila pengguna menekan tautan. TODO-DEC-02: penyedia peta. --}}
@php
    $fixed = $fence->mode === 'fixed';
    $mapUrl = $fixed ? 'https://www.openstreetmap.org/?mlat='.$fence->latitude.'&mlon='.$fence->longitude.'#map=17/'.$fence->latitude.'/'.$fence->longitude : null;
@endphp
<div class="flex flex-col gap-4 sm:flex-row sm:items-start">
    @if ($fixed)
        <svg viewBox="0 0 200 200" class="size-44 shrink-0 self-center sm:self-start" role="img" aria-label="{{ __('site::site.ui.sketch_label', ['radius' => $fence->radius_m]) }}">
            <circle cx="100" cy="100" r="82" class="fill-light stroke-royal" stroke-width="2" stroke-dasharray="6 5" />
            <line x1="100" y1="100" x2="182" y2="100" class="stroke-royal" stroke-width="2" />
            <circle cx="100" cy="100" r="7" class="fill-royal" />
            <text x="141" y="90" text-anchor="middle" class="fill-navy text-[13px] font-semibold tabular-nums">{{ __('site::site.ui.radius_value', ['radius' => $fence->radius_m]) }}</text>
        </svg>
    @endif
    <div class="min-w-0 text-sm">
        <dl class="grid gap-3 sm:grid-cols-2">
            <div><dt class="text-muted">{{ __('site::site.ui.mode') }}</dt><dd class="font-semibold">{{ __('site::site.mode.'.$fence->mode) }}</dd></div>
            <div><dt class="text-muted">{{ __('site::site.ui.effective_from') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($fence->effective_from) }}</dd></div>
            @if ($fixed)
                <div><dt class="text-muted">{{ __('site::site.ui.latitude') }}</dt><dd class="tabular-nums">{{ $fence->latitude }}</dd></div>
                <div><dt class="text-muted">{{ __('site::site.ui.longitude') }}</dt><dd class="tabular-nums">{{ $fence->longitude }}</dd></div>
                <div><dt class="text-muted">{{ __('site::site.ui.radius') }}</dt><dd class="tabular-nums">{{ __('site::site.ui.radius_value', ['radius' => $fence->radius_m]) }}</dd></div>
            @endif
        </dl>
        @if ($fixed)
            <x-ui.button :href="$mapUrl" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="arrow-top-right-on-square" class="mt-3">{{ __('site::site.ui.open_map') }}</x-ui.button>
            <p class="mt-1 text-xs text-muted">{{ __('site::site.ui.open_map_note') }}</p>
        @else
            <p class="mt-3 text-muted">{{ __('site::site.ui.mobile_note') }}</p>
        @endif
    </div>
</div>
