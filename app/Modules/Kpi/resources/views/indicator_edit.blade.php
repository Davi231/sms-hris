@php use App\Support\Concurrency\RecordVersion; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('kpi::kpi.ui.edit_indicator')" :description="$indicator->name" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.templates'), 'href' => route('kpi.templates')], ['label' => $template->code, 'href' => route('kpi.templates.show', $template)], ['label' => __('kpi::kpi.ui.edit_indicator')]]">
    <x-nav.work />
    @include('kpi::feedback')
    <x-ui.card class="max-w-3xl">
        <form method="POST" action="{{ route('kpi.indicators.update', [$template, $indicator]) }}" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($indicator->withoutRelations()) }}">
            @include('kpi::indicator_fields', ['indicator' => $indicator])
            <div class="flex flex-wrap gap-2"><x-ui.button type="submit" icon="check">{{ __('kpi::kpi.ui.save') }}</x-ui.button>
                <x-ui.button :href="route('kpi.templates.show', $template)" variant="secondary">{{ __('kpi::kpi.ui.back') }}</x-ui.button></div>
        </form>
    </x-ui.card>
</x-layouts.management>
