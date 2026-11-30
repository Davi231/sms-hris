@php use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('pay::pay.ui.salaries')" :description="__('pay::pay.ui.salaries_hint')" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('pay::pay.ui.title'), 'href' => route('pay.index')]]">
    @include('pay::feedback')
    <x-ui.card class="mb-4"><form method="GET" action="{{ route('pay.salaries') }}" class="flex flex-wrap items-end gap-3"><x-ui.input name="number" :label="__('pay::pay.ui.employee_number')" :value="$number" /><x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('common.ui.search') }}</x-ui.button></form></x-ui.card>
    @if ($employee)
        <x-ui.card class="mb-4" :title="$employee->full_name">
            @forelse ($history as $s)<div class="border-b border-line py-2 text-sm last:border-0"><p class="font-semibold tabular-nums">v{{ $s->version }} · {{ DateText::date($s->effective_from) }} <span class="font-normal text-muted">· {{ $s->reason }}</span></p>@foreach ($s->components as $c)<p class="tabular-nums break-words">{{ $c['code'] }} · {{ $c['name'] }} · {{ __('pay::pay.category.'.$c['category']) }} · {{ Number::format((float) $c['amount']) }}</p>@endforeach</div>
            @empty<p class="text-sm text-muted">{{ __('pay::pay.ui.no_salary') }}</p>@endforelse
        </x-ui.card>
    @elseif ($number !== '')<x-ui.card class="mb-4"><p class="text-sm">{{ __('pay::pay.errors.employee') }}</p></x-ui.card>@endif
    @if ($canEdit)<x-ui.card :title="__('pay::pay.ui.new_salary')"><form method="POST" action="{{ route('pay.salaries.save') }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
        <x-ui.input name="employee_number" id="salary-number" :label="__('pay::pay.ui.employee_number')" :value="old('employee_number', $number)" :required="true" /><x-ui.input name="effective_from" type="date" :label="__('pay::pay.ui.effective')" :required="true" />
        <x-ui.field :label="__('pay::pay.ui.component_lines')" id="components" :error="$errors->first('components') ?: null"><textarea id="components" name="components" rows="6" required class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm" placeholder="GAJI | Gaji pokok | basic | 0 | ya">{{ old('components') }}</textarea></x-ui.field>
        <x-ui.input name="reason" :label="__('pay::pay.ui.reason')" :required="true" /><x-ui.button type="submit" icon="check">{{ __('pay::pay.ui.save_salary') }}</x-ui.button></form></x-ui.card>@endif
</x-layouts.management>
