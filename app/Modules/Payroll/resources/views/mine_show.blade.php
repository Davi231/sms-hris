@php use Illuminate\Support\Number; $idr = fn ($n) => Number::currency((float) $n, 'IDR', precision: 0); @endphp
<x-layouts.employee :title="__('pay::pay.ui.slip').' '.$result->period->code">
    <div class="rounded-card bg-white p-4 shadow-soft"><p class="text-sm text-muted">{{ __('pay::pay.ui.net') }}</p><p class="font-display text-3xl font-bold tabular-nums break-words">{{ $idr($result->net) }}</p></div>
    @foreach (['earning', 'deduction', 'employer'] as $kind)
        @php $rows = collect($result->lines)->where('kind', $kind); @endphp
        @if ($rows->isNotEmpty())<div class="mt-3 rounded-card bg-white p-4 text-sm shadow-soft"><h2 class="mb-2 font-display font-bold">{{ __('pay::pay.kind.'.$kind) }}</h2>@foreach ($rows as $l)<p class="flex justify-between gap-3 py-1"><span class="min-w-0 break-words">{{ $l['name'] }}</span><span class="shrink-0 tabular-nums">{{ $idr($l['amount']) }}</span></p>@endforeach</div>@endif
    @endforeach
    <x-ui.button :href="route('pay.mine.download', $result)" variant="accent" icon="arrow-down-tray" class="mt-3 w-full justify-center" data-no-busy>{{ __('pay::pay.ui.download') }}</x-ui.button>
    <x-ui.button :href="route('pay.mine')" variant="secondary" icon="chevron-left" class="mt-2 w-full justify-center">{{ __('pay::pay.ui.back') }}</x-ui.button>
</x-layouts.employee>
