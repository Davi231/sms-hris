@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('kpi::kpi.ui.new_template')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.templates'), 'href' => route('kpi.templates')], ['label' => __('kpi::kpi.ui.new_template')]]">
    <x-nav.work />
    @include('kpi::feedback')
    <x-ui.card class="max-w-2xl">
        <form method="POST" action="{{ route('kpi.templates.store') }}" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="code" :label="__('kpi::kpi.ui.code')" :value="old('code')" :required="true" maxlength="30" />
            <x-ui.input name="name" :label="__('kpi::kpi.ui.name')" :value="old('name')" :required="true" maxlength="120" />
            <x-ui.input name="description" :label="__('kpi::kpi.ui.notes')" :value="old('description')" maxlength="500" />
            <x-ui.button type="submit" icon="plus">{{ __('kpi::kpi.ui.create') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.management>
