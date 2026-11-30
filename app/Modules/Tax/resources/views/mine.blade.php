@php use Illuminate\Support\Number; @endphp
<x-layouts.employee :title="__('tax::tax.ui.mine_title')">
    <ul class="space-y-2">
        @forelse ($rows as $r)<li class="flex flex-wrap justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft"><span class="font-semibold">{{ $periods[$r->period_id]->code }}</span><span class="tabular-nums">{{ __('tax::tax.ui.amount') }}: <strong>{{ $r->amount === null ? __('tax::tax.ui.unavailable') : Number::format((float) $r->amount) }}</strong></span></li>
        @empty<li><x-ui.card><x-ui.empty-state icon="receipt-percent" :title="__('tax::tax.ui.mine_empty_title')" :description="__('tax::tax.ui.mine_empty_body')" /></x-ui.card></li>@endforelse
    </ul>
</x-layouts.employee>
