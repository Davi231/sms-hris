@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('frm::frm.ui.new_template')" :description="__('frm::frm.ui.new_description')"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title'), 'href' => route('frm.index')], ['label' => __('frm::frm.ui.new_template')]]">
    <x-nav.work />
    @include('frm::partials_feedback')
    <x-ui.card>
        <form method="POST" action="{{ route('frm.store') }}" class="max-w-2xl space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="code" :label="__('frm::frm.ui.code')" :value="old('code')" :required="true" :hint="__('frm::frm.ui.code_hint')" />
            <x-ui.input name="name" :label="__('frm::frm.ui.name')" :value="old('name')" :required="true" />
            <x-ui.input name="description" :label="__('frm::frm.ui.description_label')" :value="old('description')" />
            <x-ui.button type="submit" icon="plus">{{ __('frm::frm.ui.create') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.management>
