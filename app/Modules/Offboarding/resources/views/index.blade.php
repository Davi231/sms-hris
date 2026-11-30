@php use App\Modules\Offboarding\Models\OffboardingCase; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('off::off.ui.title')" :description="__('off::off.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('off::off.ui.title'), 'href' => route('off.index')]]">
    <x-nav.administration />
    @include('off::feedback')
    <form method="GET" action="{{ route('off.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('off::off.ui.status')" :placeholder="__('common.ui.all')">@foreach (OffboardingCase::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('off::off.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('off.index')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $c->employee->full_name }}</h2>@include('off::status', ['status' => $c->getAttribute('status')])</div>
                    <p class="text-muted break-words tabular-nums">{{ $c->number() }} · {{ __('off::off.type.'.$c->type) }} · {{ DateText::date($c->effective_date) }}</p></div>
                <x-ui.button :href="route('off.show', $c)" variant="secondary" size="sm" icon="arrow-right">{{ __('off::off.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="arrow-right-start-on-rectangle" :title="$search !== '' || $status !== '' ? __('common.ui.empty_no_results_title') : __('off::off.ui.empty_title')" :description="__('off::off.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
        @if ($canCreate)
            <x-ui.card :title="__('off::off.ui.new')"><form method="POST" action="{{ route('off.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="employee_number" :label="__('off::off.ui.employee_number')" :value="old('employee_number')" :required="true" />
                @include('off::fields', ['case' => null])
                <div class="self-end"><x-ui.button type="submit" icon="paper-airplane">{{ __('off::off.ui.submit') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
