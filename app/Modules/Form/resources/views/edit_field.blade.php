@php use App\Support\Concurrency\RecordVersion; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('frm::frm.ui.edit_field')" :description="$template->code.' · '.$field->label"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title'), 'href' => route('frm.index')], ['label' => $template->code, 'href' => route('frm.show', $template)], ['label' => __('frm::frm.ui.edit_field')]]">
    <x-nav.work />
    @include('frm::partials_feedback')
    <x-ui.card>
        <form method="POST" action="{{ route('frm.fields.update', [$template, $field]) }}" class="max-w-2xl space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($field->withoutRelations()) }}">
            @include('frm::field_form')
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit" icon="check">{{ __('frm::frm.ui.save_field') }}</x-ui.button>
                <x-ui.button :href="route('frm.show', $template)" variant="secondary" icon="arrow-left">{{ __('frm::frm.ui.back') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.management>
