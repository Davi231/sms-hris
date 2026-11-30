@php use App\Modules\Billing\Models\Rate; use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('bil::bil.ui.rates')" :description="__('bil::bil.ui.rates_help')" :breadcrumbs="[['label' => __('bil::bil.ui.title'), 'href' => route('bil.index')], ['label' => __('bil::bil.ui.rates')]]">
    @include('bil::feedback')
    <div class="space-y-4">
        <x-ui.card :padded="false">
            @forelse ($rates as $r)
                <div class="flex flex-wrap justify-between gap-2 border-b border-field/20 p-4 text-sm last:border-0"><span class="min-w-0 break-words"><span class="font-semibold">{{ $projects[$r->project_id]->code }}</span> · {{ $r->position_id ? $positions->get($r->position_id) : __('bil::bil.ui.all_positions') }}</span><span class="tabular-nums">{{ Number::currency($r->rate, 'IDR', precision: 0) }} / {{ __('bil::bil.unit.'.$r->unit) }} · {{ DateText::date($r->effective_from) }}</span></div>
            @empty
                <x-ui.empty-state icon="calculator" :title="__('bil::bil.ui.no_rate_title')" :description="__('bil::bil.ui.no_rate_body')" />
            @endforelse
        </x-ui.card>
        @if ($manageable->isNotEmpty())
            <x-ui.card :title="__('bil::bil.ui.new_rate')"><form method="POST" action="{{ route('bil.rates.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="project_id" :label="__('bil::bil.ui.project')">@foreach ($manageable as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ $p->name }}</option>@endforeach</x-ui.select>
                <x-ui.select name="position_id" :label="__('bil::bil.ui.position')" :placeholder="__('bil::bil.ui.all_positions')">@foreach ($positions as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-ui.select>
                <x-ui.select name="unit" :label="__('bil::bil.ui.unit')">@foreach (Rate::UNITS as $u)<option value="{{ $u }}">{{ __('bil::bil.unit.'.$u) }}</option>@endforeach</x-ui.select>
                <x-ui.input name="rate" type="number" min="1" :label="__('bil::bil.ui.rate')" :required="true" /><x-ui.input name="effective_from" type="date" :label="__('bil::bil.ui.effective_from')" :required="true" />
                <div class="self-end"><x-ui.button type="submit" icon="check">{{ __('bil::bil.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
