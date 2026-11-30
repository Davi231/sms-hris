<x-layouts.management :title="$result->employee->full_name" :description="$period->code" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('pay::pay.ui.title'), 'href' => route('pay.index')]]">
    <x-ui.card class="max-w-3xl"><pre class="whitespace-pre-wrap text-sm break-words">{{ $text }}</pre></x-ui.card>
</x-layouts.management>
