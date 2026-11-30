@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('pay::pay.ui.title')" :description="__('pay::pay.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('pay::pay.ui.title'), 'href' => route('pay.index')]]">
    <x-nav.compensation />
    @include('pay::feedback')
    <div class="mb-3 flex justify-end"><x-ui.button :href="route('pay.salaries')" variant="secondary" icon="banknotes">{{ __('pay::pay.ui.salaries') }}</x-ui.button></div>
    <div class="space-y-3">
        @forelse ($periods as $p)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold">{{ $p->code }}</h2>@include('pay::status', ['status' => $p->getAttribute('status')])</div><p class="text-muted tabular-nums">{{ __('pay::pay.type.'.$p->type) }} · {{ DateText::date($p->period_start) }} – {{ DateText::date($p->period_end) }}@if ($p->published_at) · {{ __('pay::pay.ui.published') }}@endif</p></div>
                <x-ui.button :href="route('pay.show', $p)" variant="secondary" size="sm" icon="arrow-right">{{ __('pay::pay.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty<x-ui.card><x-ui.empty-state icon="banknotes" :title="__('pay::pay.ui.empty_title')" :description="__('pay::pay.ui.empty_body')" /></x-ui.card>@endforelse
        {{ $periods->links() }}
        @if ($canCreate)<x-ui.card :title="__('pay::pay.ui.new_period')"><form method="POST" action="{{ route('pay.store') }}" class="grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="month" type="month" :label="__('pay::pay.ui.month')" :required="true" /><x-ui.input name="start" type="date" :label="__('pay::pay.ui.start')" /><x-ui.input name="end" type="date" :label="__('pay::pay.ui.end')" /><div class="self-end"><x-ui.button type="submit" icon="plus">{{ __('pay::pay.ui.create') }}</x-ui.button></div></form></x-ui.card>@endif
        @if ($canAdjust && $sources->isNotEmpty())<x-ui.card :title="__('pay::pay.ui.new_adjustment')"><form method="POST" action="{{ route('pay.store') }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <div class="w-64"><x-ui.select name="source_id" :label="__('pay::pay.ui.source')">@foreach ($sources as $s)<option value="{{ $s->id }}">{{ $s->code }}</option>@endforeach</x-ui.select></div><x-ui.button type="submit" variant="secondary" icon="plus">{{ __('pay::pay.ui.create') }}</x-ui.button></form></x-ui.card>@endif
    </div>
</x-layouts.management>
