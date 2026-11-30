@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('per::per.ui.create')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('per::per.ui.title'), 'href' => route('per.index')], ['label' => __('per::per.ui.create')]]">
    <x-nav.work />
    @include('per::feedback')
    <form method="GET" action="{{ route('per.create') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-44"><x-ui.input name="period" type="month" :label="__('per::per.ui.period')" :value="$period" :required="true" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('per::per.ui.show_list') }}</x-ui.button>
    </form>
    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty-state icon="chart-bar-square" :title="__('per::per.ui.eligible_empty_title')" :description="__('per::per.ui.eligible_empty_body')" /></x-ui.card>
    @else
        <form method="POST" action="{{ route('per.store') }}" class="space-y-4">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.card :title="__('per::per.ui.eligible')">
                <ul class="grid gap-x-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($rows as $a)
                        <li><label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                            <input type="checkbox" name="assessment_ids[]" value="{{ $a->id }}" checked class="ui-check size-5 shrink-0 appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
                            <span class="min-w-0 break-words">{{ $a->employee->full_name }} <span class="text-muted tabular-nums">{{ $a->employee->employee_number }} · {{ $a->number() }}@if ($a->site) · {{ $a->site->name }}@endif</span></span>
                        </label></li>
                    @endforeach
                </ul>
            </x-ui.card>
            <x-ui.button type="submit" icon="check">{{ __('per::per.ui.create_selected') }}</x-ui.button>
        </form>
    @endif
</x-layouts.management>
