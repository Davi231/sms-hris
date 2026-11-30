@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('lev::lev.ui.record')" :description="__('lev::lev.ui.record_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.title'), 'href' => route('lev.index')], ['label' => __('lev::lev.ui.record')]]">
    <x-nav.time /><x-nav.leave />
    @include('lev::partials_feedback')
    <form method="GET" action="{{ route('lev.create') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-60"><x-ui.input name="number" :label="__('lev::lev.ui.employee_number')" :value="$number" :required="true" /></div>
        <x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('lev::lev.ui.find') }}</x-ui.button>
    </form>
    @if ($unknown)<x-ui.alert class="mb-4">{{ __('lev::lev.errors.unknown_employee') }}</x-ui.alert>@endif
    @if ($employee)
        <x-ui.card :title="$employee->full_name">
            <form method="POST" action="{{ route('lev.store') }}" enctype="multipart/form-data" class="max-w-2xl space-y-3">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}">
                @include('lev::form_fields', ['leave' => null])
                <x-ui.button type="submit" icon="paper-airplane">{{ __('lev::lev.ui.send') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif
</x-layouts.management>
