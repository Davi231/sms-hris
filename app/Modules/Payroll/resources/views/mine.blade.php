@php use Illuminate\Support\Number; @endphp
<x-layouts.employee :title="__('pay::pay.ui.mine_title')">
    <ul class="space-y-2">
        @forelse ($rows as $r)<li><a href="{{ route('pay.mine.show', $r) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft"><span class="font-semibold">{{ $r->period->code }}</span><span class="font-display text-lg font-bold tabular-nums">{{ Number::currency((float) $r->net, 'IDR', precision: 0) }}</span></a></li>
        @empty<li><x-ui.card><x-ui.empty-state icon="wallet" :title="__('pay::pay.ui.mine_empty_title')" :description="__('pay::pay.ui.mine_empty_body')" /></x-ui.card></li>@endforelse
    </ul>
    @can('TAX.view')<x-ui.button :href="route('tax.mine')" variant="secondary" :arrow="true" class="mt-3 w-full justify-center">{{ __('tax::tax.ui.mine_title') }}</x-ui.button>@endcan
    @can('BEN.view')<x-ui.button :href="route('ben.mine')" variant="secondary" :arrow="true" class="mt-2 w-full justify-center">{{ __('ben::ben.ui.mine_title') }}</x-ui.button>@endcan
</x-layouts.employee>
