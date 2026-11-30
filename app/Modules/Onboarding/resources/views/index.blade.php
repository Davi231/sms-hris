@php use App\Modules\Onboarding\Models\OnboardingCase; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('onb::onb.ui.title')" :description="__('onb::onb.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('onb::onb.ui.title'), 'href' => route('onb.index')]]">
    <x-nav.administration />
    @include('onb::feedback')
    <form method="GET" action="{{ route('onb.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-56"><x-ui.select name="status" :label="__('onb::onb.ui.status')" :placeholder="__('common.ui.all')">@foreach (OnboardingCase::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('onb::onb.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @can('ONB.update')<x-ui.button :href="route('onb.requirements')" variant="secondary" icon="list-bullet">{{ __('onb::onb.ui.requirements') }}</x-ui.button>@endcan
    </form>
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $c->employee->full_name }}</h2>@include('onb::status', ['status' => $c->getAttribute('status')])</div>
                    <p class="text-muted break-words tabular-nums">{{ $c->employee->employee_number }} · {{ __('onb::onb.ui.start_on', ['date' => DateText::date($c->start_date)]) }} · {{ __('onb::onb.ui.pic') }}: {{ $c->pic?->name ?? '–' }}</p>
                    @if (! in_array($c->getAttribute('status'), ['active', 'cancelled']))<p class="font-semibold">{{ __('onb::onb.ui.missing_count', ['count' => $missing[$c->id]]) }}</p>@endif</div>
                <x-ui.button :href="route('onb.show', $c)" variant="secondary" size="sm" icon="arrow-right">{{ __('onb::onb.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="user-plus" :title="$status !== '' ? __('common.ui.empty_no_results_title') : __('onb::onb.ui.empty_title')" :description="__('onb::onb.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
        @if ($canCreate)<x-ui.card :title="__('onb::onb.ui.manual')"><form method="POST" action="{{ route('onb.store') }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="employee_number" :label="__('onb::onb.ui.employee_number')" :required="true" /><x-ui.input name="start_date" type="date" :label="__('onb::onb.ui.start')" :required="true" /><x-ui.button type="submit" icon="plus">{{ __('onb::onb.ui.create') }}</x-ui.button></form></x-ui.card>@endif
    </div>
</x-layouts.management>
