@php use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('tax::tax.ui.title')" :description="__('tax::tax.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('tax::tax.ui.title')]]">
    <x-nav.compensation />
    @include('tax::feedback')
    <x-ui.card class="mb-4" :title="__('tax::tax.ui.results')">
        @if ($period)
            <form method="GET" action="{{ route('tax.index') }}" class="mb-3 flex flex-wrap items-end gap-3"><div class="w-64"><x-ui.select name="period" :label="__('tax::tax.ui.period')">@foreach ($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->code }}</option>@endforeach</x-ui.select></div><x-ui.button type="submit" variant="secondary">{{ __('common.ui.apply') }}</x-ui.button>
                @if ($canExport)<x-ui.button :href="route('tax.export', ['period' => $period->id])" variant="secondary" icon="arrow-down-tray" data-no-busy>{{ __('tax::tax.ui.export') }}</x-ui.button>@endif</form>
            @forelse ($results as $r)
                <div class="border-b border-line py-2 text-sm last:border-0"><p class="break-words tabular-nums"><strong>{{ $r->employee->full_name }}</strong> · {{ __('tax::tax.status.'.$r->status) }}@if ($r->issue) · {{ __('tax::tax.issue.'.$r->issue) }}@endif · {{ __('tax::tax.ui.base') }} {{ $r->base === null ? '–' : Number::format((float) $r->base) }} · {{ __('tax::tax.ui.amount') }} <strong>{{ $r->amount === null ? __('tax::tax.ui.unavailable') : Number::format((float) $r->amount) }}</strong></p>
                    @if ($canCalculate && $r->rule?->method === 'manual')<form method="POST" action="{{ route('tax.amount', $r) }}" class="mt-1 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.input name="amount" id="amount-{{ $r->id }}" :label="__('tax::tax.ui.amount')" inputmode="decimal" :required="true" /><x-ui.input name="reason" id="reason-{{ $r->id }}" :label="__('tax::tax.ui.reason')" :required="true" /><x-ui.button type="submit" variant="secondary" icon="check">{{ __('tax::tax.ui.save') }}</x-ui.button></form>@endif</div>
            @empty<p class="text-sm text-muted">{{ __('tax::tax.ui.no_result') }}</p>@endforelse
            @if ($canReview && $results->contains('status', 'calculated'))<form method="POST" action="{{ route('tax.review') }}" class="mt-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="period" value="{{ $period->id }}"><x-ui.button type="submit" icon="check-badge">{{ __('tax::tax.ui.review') }}</x-ui.button></form>@endif
        @else<p class="text-sm text-muted">{{ __('tax::tax.ui.no_period') }}</p>@endif
    </x-ui.card>
    <x-ui.card class="mb-4" :title="__('tax::tax.ui.rules')">
        @forelse ($rules as $rule)<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0"><p class="break-words tabular-nums">v{{ $rule->version }} · {{ __('tax::tax.method.'.$rule->method) }}@if ($rule->percent !== null) {{ $rule->percent }}%@endif · {{ DateText::date($rule->effective_from) }} · {{ __('tax::tax.status.'.$rule->status) }} · {{ $rule->note }}</p>
            @if ($canReview && $rule->status === 'draft')<form method="POST" action="{{ route('tax.rules.activate', $rule) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" size="sm" variant="secondary">{{ __('tax::tax.ui.activate') }}</x-ui.button></form>@endif</div>
        @empty<p class="text-sm text-muted">{{ __('tax::tax.ui.no_rule') }}</p>@endforelse
        @if ($canCalculate)<form method="POST" action="{{ route('tax.rules') }}" class="mt-3 grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.select name="method" :label="__('tax::tax.ui.method')">@foreach (['manual', 'flat_percent'] as $m)<option value="{{ $m }}">{{ __('tax::tax.method.'.$m) }}</option>@endforeach</x-ui.select><x-ui.input name="percent" :label="__('tax::tax.ui.percent')" inputmode="decimal" /><x-ui.input name="effective_from" id="rule-from" type="date" :label="__('tax::tax.ui.effective')" :required="true" /><x-ui.input name="note" :label="__('tax::tax.ui.note')" :required="true" />
            <div><x-ui.button type="submit" variant="secondary" icon="plus">{{ __('tax::tax.ui.add_rule') }}</x-ui.button></div></form>@endif
    </x-ui.card>
    <x-ui.card :title="__('tax::tax.ui.profiles')">
        @foreach ($profiles as $p)<p class="border-b border-line py-2 text-sm last:border-0 break-words tabular-nums"><strong>{{ $names->get($p->employee_id) }}</strong> · {{ $p->tax_status }} · {{ $p->tax_number_masked ?? '–' }} · {{ DateText::date($p->effective_from) }}</p>@endforeach
        @if ($canCalculate)<form method="POST" action="{{ route('tax.profiles') }}" class="mt-3 grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="employee_number" :label="__('tax::tax.ui.employee_number')" :required="true" /><x-ui.input name="tax_status" :label="__('tax::tax.ui.tax_status')" :required="true" /><x-ui.input name="tax_number" :label="__('tax::tax.ui.tax_number')" /><x-ui.input name="effective_from" id="profile-from" type="date" :label="__('tax::tax.ui.effective')" :required="true" />
            <div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('tax::tax.ui.save_profile') }}</x-ui.button></div></form>@endif
    </x-ui.card>
</x-layouts.management>
